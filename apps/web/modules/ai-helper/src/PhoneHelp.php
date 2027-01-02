<?php

namespace Modules\AiHelper;

use App\Models\User;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** The field app: questions of farmers to answer, and the officer's own questions. */
class PhoneHelp
{
    public function __construct(private readonly Helper $helper, private readonly Library $library, private readonly Access $access) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function do(string $about, User $me, array $data): array
    {
        $check = Validator::make($data, match ($about) {
            'send' => ['id' => 'required|uuid', 'words' => 'required|string|max:300', 'voice' => 'boolean'],
            'reply' => ['id' => 'required|uuid', 'text' => 'required|string|min:2|max:600'],
            'helped' => ['id' => 'required|uuid', 'yes' => 'required|boolean'],
            default => ['id' => 'required|uuid'],
        });
        if ($check->fails()) {
            return $this->refused('Something is missing. Write it again.');
        }
        $clean = $check->validated();
        $question = Question::find($clean['id']);
        try {
            if ($about === 'send') {
                $area = $this->areaOf($me);
                if ($area === null) {
                    return $this->refused('You have no role here any more.');
                }
                if ($question === null) {
                    $this->helper->ask($me, null, $area, ['words' => $clean['words'], 'voice' => (bool) ($clean['voice'] ?? false), 'channel' => 'app', 'id' => $clean['id']]);
                }

                return ['status' => 'done'];
            }
            if ($question === null) {
                return $this->refused('This question is not there any more.');
            }
            if ($about === 'helped') {
                if ($question->asker_id !== $me->id) {
                    return $this->refused('This is not your question.');
                }
                $this->helper->helped($question, (bool) $clean['yes']);
            } elseif ($about === 'reply') {
                $this->helper->reply($me, $question, $clean['text']);
            } else {
                $this->helper->pass($me, $question);
            }
        } catch (Wrong $wrong) {
            return $this->refused($wrong->getMessage());
        }

        return ['status' => 'done'];
    }

    /** @return array{string, Closure(): mixed} What the phone needs to answer without network. It has the lessons and the advice already. */
    public function book(User $me): array
    {
        $paths = $this->access->where($me, 'farmers.write') ?: $this->access->where($me, 'training.write');

        return [$paths === [] ? 'no' : $this->library->mark().md5(implode($paths)), fn () => $paths === [] ? null : [
            'book' => Finder::book(),
            'passages' => array_values(array_map(fn (Passage $one): array => ['id' => $one->id, 'kind' => $one->kind, 'source' => $one->source, 'title' => (object) $one->title, 'text' => (object) $one->text, 'picture' => $one->picture, 'by' => $one->by, 'more' => (object) $one->more],
                array_filter($this->library->forPhones(), fn (Passage $one): bool => collect($paths)->contains(fn (string $path): bool => $one->for($path))))),
        ]];
    }

    /** @return array{string, Closure(): mixed} */
    public function questions(User $me): array
    {
        $open = $this->helper->open($me)->orderByRaw("kind = 'danger' DESC, created_at")->limit(60)->get();
        $mine = Question::query()->where('asker_id', $me->id)->where('created_at', '>', now()->subDays(60))->orderByDesc('created_at')->limit(15)->get();

        return [md5($open->pluck('id')->implode(',').$mine->map(fn (Question $one): string => $one->id.$one->state.$one->updated_at->getTimestampMs())->implode(',').$mine->contains(fn (Question $one): bool => $one->lost())), fn () => [
            'open' => $this->forAnswer($open), 'mine' => $mine->map(fn (Question $one): array => $this->helper->toPage($one))->all(),
        ]];
    }

    /**
     * @param  Collection<int, Question>  $open
     * @return list<array<string, mixed>>
     */
    public function forAnswer(Collection $open): array
    {
        $farmers = DB::table('farmers')->whereIn('id', $open->pluck('farmer_id')->filter()->unique())->get(['id', 'name', 'phone', 'face', 'language'])->keyBy('id');
        $people = DB::table('users')->whereIn('id', $open->whereNull('farmer_id')->pluck('asker_id')->unique())->pluck('name', 'id');
        $areas = Area::query()->whereIn('id', $open->pluck('area_id')->unique())->pluck('name', 'id');

        return array_values($open->map(function (Question $one) use ($farmers, $people, $areas): array {
            $farmer = $farmers[$one->farmer_id ?? ''] ?? null;

            return ['id' => $one->id, 'words' => $one->words, 'kind' => $one->kind, 'at' => $one->created_at->toIso8601String(), 'farmer' => $one->farmer_id, 'name' => $farmer->name ?? $people[$one->asker_id] ?? '', 'phone' => $farmer?->phone, 'face' => $farmer?->face, 'language' => $one->language,
                'ward' => $areas[$one->area_id] ?? '', 'expert' => $one->for_expert, 'unhappy' => $one->helped === false, 'sentences' => $one->answer['sentences'] ?? []];
        })->all());
    }

    public function areaOf(User $me): ?Area
    {
        return $this->access->of($me)->sortBy(fn ($one): int => strlen($one->area->path))->first()?->area;
    }

    /** @return array{status: string, message: string} */
    private function refused(string $message): array
    {
        return ['status' => 'refused', 'message' => Str::limit($message, 200)];
    }
}
