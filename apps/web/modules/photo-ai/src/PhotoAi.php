<?php

namespace Modules\PhotoAi;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\Integrations\Connection;
use App\Platform\People\Access;
use App\Platform\Settings\Settings;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Crops\Crop;
use Modules\Crops\Farm;
use Modules\Crops\Problem;

/** Asks a service about a photo, and keeps what the officer decided. The farmer only ever sees the words of the officer. */
class PhotoAi
{
    public const LIMIT = 500;

    /** Before so many decisions a percentage says nothing. */
    public const ENOUGH = 20;

    private bool $looked = false;

    private ?Eyes $eyes = null;

    public function __construct(private readonly Settings $settings, private readonly Access $access, private readonly History $history, private readonly Farm $farm) {}

    /** Null: no key yet, and then everything works as before. */
    public function eyes(): ?Eyes
    {
        if (! $this->looked) {
            $this->looked = true;
            $connection = Connection::query()->where('provider', 'kindwise')->where('status', 'works')->first();
            $this->eyes = match (true) {
                $connection !== null => new Kindwise($connection->credentials['api_key']),
                $this->settings->get('photo-ai.example') === true && ! app()->isProduction() => new ExampleEyes,
                default => null,
            };
        }

        return $this->eyes;
    }

    public function limit(): int
    {
        return (int) $this->settings->get('photo-ai.limit', self::LIMIT);
    }

    public function used(): int
    {
        return Look::query()->where('created_at', '>=', now()->startOfMonth())->where('example', false)
            ->where(fn ($query) => $query->whereNotNull('sent_at')->orWhere('status', 'waiting'))->count();
    }

    /**
     * The officer has looked first, and says that no person is in the photo.
     *
     * @param  bool  $later  The photo is still on the way from the phone
     */
    public function ask(User $by, Problem $problem, bool $later = false): Look
    {
        $eyes = $this->eyes() ?? throw new Wrong('The photo AI is not connected.');
        $crop = (string) $problem->planting->crop->key;
        match (true) {
            $problem->photo_path === null && ! $later => throw new Wrong('There is no photo.'),
            ! $eyes->knows($crop) => throw new Wrong('The photo AI does not know this crop.'),
            ! $eyes instanceof ExampleEyes && $this->used() >= $this->limit() => throw new Wrong('The photos of this month are used up.'),
            default => null,
        };
        try {
            return DB::transaction(function () use ($by, $problem, $eyes, $crop): Look {
                Look::where('problem_id', $problem->id)->get()->filter->lost()->each->update(['status' => 'failed', 'message' => 'No answer came.']);
                $look = Look::create([
                    'problem_id' => $problem->id, 'farmer_id' => $problem->farmer_id, 'area_path' => $problem->area_path, 'crop' => $crop, 'service' => $eyes->key(), 'example' => $eyes instanceof ExampleEyes, 'asked_by' => $by->name,
                ]);
                $this->history->record('photo.asked', 'farmer', $problem->farmer_id, $problem->farmer->number, after: ['service' => $eyes->name()], actor: $by);
                if ($problem->photo_path !== null) {
                    AskPhoto::dispatch($look->id)->afterCommit();
                }

                return $look;
            });
        } catch (UniqueConstraintViolationException) {
            throw new Wrong('Somebody asked already.');
        }
    }

    /** The photo arrived after the question. */
    public function arrived(Problem $problem): void
    {
        $look = Look::where('problem_id', $problem->id)->where('status', 'waiting')->whereNull('sent_at')->first();
        if ($look !== null) {
            AskPhoto::dispatch($look->id)->afterCommit();
        }
    }

    /** @param string $right The key of a suggestion, or "none" */
    public function decide(User $by, Look $look, string $right): void
    {
        $keys = array_column($look->suggestions, 'key');
        if ($look->status !== 'done' || ($right !== Look::NONE && ! in_array($right, $keys, true))) {
            throw new Wrong('Choose one of these, or none.');
        }
        DB::transaction(function () use ($by, $look, $right, $keys): void {
            $look->update(['right' => $right, 'agreed' => $right === ($keys[0] ?? null), 'decided_by' => $by->name, 'decided_at' => now()]);
            $this->history->record('photo.decided', 'farmer', $look->farmer_id, (string) DB::table('farmers')->where('id', $look->farmer_id)->value('number'), after: ['agreed' => $look->agreed], actor: $by);
            $this->heard($look->farmer_id);
        });
    }

    /** What is still at the service after a bad day there. Every night again, also when the module is off. */
    public function eraseTheRest(): void
    {
        Look::whereNotNull('token')->where('created_at', '<', now()->subHour())->orderBy('created_at')->limit(1000)->pluck('id')->each(fn (string $id) => ForgetPhoto::dispatch($id));
    }

    /** The phones of the ward hear it with the farmer. */
    public function heard(string $farmer): void
    {
        DB::table('farmers')->where('id', $farmer)->update(['updated_at' => now()]);
    }

    /**
     * Beside each problem in the office: may somebody ask, and what was the answer.
     *
     * @param  list<Problem>  $problems
     * @return array<string, array<string, mixed>>
     */
    public function beside(array $problems): array
    {
        $eyes = $this->eyes();
        $looks = Look::query()->whereIn('problem_id', array_map(fn (Problem $one): string => $one->id, $problems))->orderBy('created_at')->get()->keyBy('problem_id');
        $all = [];
        foreach ($problems as $one) {
            $look = $looks[$one->id] ?? null;
            $knows = $eyes?->knows((string) $one->planting->crop->key) ?? false;
            if ($look !== null || ($eyes !== null && $one->photo_path !== null)) {
                $all[$one->id] = ['look' => $look?->toPage(), 'service' => $eyes?->name(), 'ask' => $eyes !== null && $one->photo_path !== null && $knows && $one->closed_at === null && ($look === null || $look->status === 'failed' || $look->lost()), 'knows' => $knows];
            }
        }

        return $all;
    }

    /**
     * @param  list<string>  $farmers
     * @return array<string, array<string, array<string, mixed>>> Farmer => problem => what was seen
     */
    public function facts(array $farmers): array
    {
        $all = [];
        foreach (Look::query()->whereIn('farmer_id', $farmers)->where('created_at', '>', now()->subDays(60))->orderBy('created_at')->get() as $one) {
            $all[$one->farmer_id][$one->problem_id] = $one->toPage();
        }

        return $all;
    }

    /** @return array{string, Closure(): mixed} */
    public function news(User $me): array
    {
        $eyes = $this->access->where($me, 'farmers.write') === [] ? null : $this->eyes();
        $value = $eyes === null ? null : ['name' => $eyes->name(), 'example' => $eyes instanceof ExampleEyes, 'crops' => Crop::query()->open()->whereNotNull('key')->get(['id', 'key'])->filter(fn (Crop $one): bool => $eyes->knows((string) $one->key))->pluck('id')->values()->all()];

        return [md5((string) json_encode($value)), fn () => $value];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function fromPhone(string $about, User $me, array $data): array
    {
        $check = Validator::make($data, ['problem' => 'required|uuid', ...($about === 'ask' ? ['no_person' => 'accepted'] : ['right' => 'required|string|max:80', 'answer' => 'required|string|max:400'])], [
            'no_person.*' => 'Look first if a person is in the photo.', 'answer.*' => 'Write what the farmer can do.', '*' => 'This is not complete.',
        ]);
        if ($check->fails()) {
            return $this->refused($check->errors()->first());
        }
        $problem = Problem::with(['planting.crop', 'farmer.area'])->find($data['problem']);
        if ($problem === null || ! $this->access->may($me, 'farmers.write', $problem->farmer->area)) {
            return $this->refused('This is not there any more.');
        }
        try {
            if ($about === 'ask') {
                try {
                    $this->ask($me, $problem, later: true);
                } catch (Wrong $wrong) {
                    $this->said($me, $problem, $wrong->getMessage());
                }
            } else {
                $look = Look::where('problem_id', $problem->id)->where('status', 'done')->first() ?? throw new Wrong('This is not there any more.');
                DB::transaction(function () use ($me, $look, $problem, $data): void {
                    $this->decide($me, $look, $data['right']);
                    $this->farm->answer($me, $problem, $data['answer'], false);
                });
            }
        } catch (Wrong $wrong) {
            return $this->refused($wrong->getMessage());
        }

        return ['status' => 'done'];
    }

    /** A question that cannot go out must not hold up the other work of this farmer on the phone. The officer reads why. */
    private function said(User $me, Problem $problem, string $why): void
    {
        if (Look::where('problem_id', $problem->id)->doesntExist()) {
            Look::create([
                'problem_id' => $problem->id, 'farmer_id' => $problem->farmer_id, 'area_path' => $problem->area_path, 'crop' => (string) $problem->planting->crop->key, 'service' => $this->eyes()?->key() ?? 'none', 'status' => 'failed', 'message' => $why, 'asked_by' => $me->name,
            ]);
        }
        $this->heard($problem->farmer_id);
    }

    /** @return array{status: string, message: string} */
    private function refused(string $message): array
    {
        return ['status' => 'refused', 'message' => $message];
    }
}
