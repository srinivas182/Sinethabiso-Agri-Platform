<?php

namespace Modules\Weighing;

use App\Models\User;
use App\Platform\Field\Produce;
use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Farmers\Farmer;

/** Everything that happens to a slip. */
class Scale
{
    /** A load takes what was weighed in the last days. Older food is not fresh. */
    public const LOT_DAYS = 14;

    public function __construct(private readonly History $history, private readonly Produce $produce, private readonly Locks $locks, private readonly Access $access) {}

    /**
     * @param  array{product: string, crates: list<float|int|string>, tare?: float|int|string|null, point?: string|null, source?: string|null}  $data
     * @param  string|null  $number  from a phone that had no network
     */
    public function weigh(User $by, Farmer $farmer, array $data, Carbon $at, ?string $number = null): Weighing
    {
        $product = $this->produce->find($data['product']) ?? throw new Wrong('This is not on the list any more. Choose again.');
        $day = $number === null ? $at->copy()->startOfDay() : Weighing::dayOf($number) ?? throw new Wrong('The number of this slip is wrong.');
        // The phone of a clerk may be a few hours beside the clock here, and never a day.
        if ($number !== null && abs($day->diffInHours($at->copy()->startOfDay())) > 24) {
            throw new Wrong('The day of this slip is wrong. Look at the clock of the phone.');
        }
        $point = isset($data['point']) ? Point::where('area_id', $farmer->area_id)->find($data['point']) : null;
        $eggs = $product['unit'] === 'eggs';
        $crates = array_map(fn ($one): float => round((float) $one, $eggs ? 0 : 2), $data['crates']);
        $tare = $eggs ? 0.0 : round((float) ($data['tare'] ?? 0), 2);
        $net = Answers::net($crates, $tare);
        if ($net <= 0 || min($crates) <= $tare) {
            throw new Wrong('A full crate must be heavier than an empty one.');
        }
        $hold = $this->produce->of([$farmer->id], $day)[$farmer->id][$product['key']] ?? null;

        return DB::transaction(function () use ($by, $farmer, $product, $point, $crates, $tare, $net, $hold, $day, $at, $number, $data): Weighing {
            $slip = new Weighing([
                'number' => $number ?? Weighing::newNumber($day), 'weighed_on' => $day, 'farmer_id' => $farmer->id, 'area_id' => $farmer->area_id, 'area_path' => $farmer->area_path, 'point_id' => $point?->id,
                'product' => $product['key'], 'name' => $product['name'], 'picture' => $product['picture'], 'unit' => $product['unit'], 'crates' => $crates, 'tare' => $tare, 'net' => $net, 'first_net' => $net,
                'source' => $data['source'] ?? 'hand', 'by_id' => $by->id, 'by_name' => $by->name, 'weighed_at' => $at,
                // Spray or medicine is still on it: nobody buys it, and no grade can change that.
                ...($hold === null ? [] : ['hold_until' => $hold['until'], 'hold_why' => $hold['why'], 'grade' => 'refused', 'reason' => $hold['why'], 'graded_at' => now(), 'graded_by' => 'Tshala']),
            ]);
            try {
                DB::transaction(fn () => $slip->save());
            } catch (UniqueConstraintViolationException) {
                throw new Wrong('This slip was sent before.');
            }
            $this->note('weight.added', $by, $slip, $farmer, array_filter(['what' => $product['name']['en'], 'net' => $net, 'refused' => $hold['why'] ?? null]));

            return $slip;
        });
    }

    /** Never by the person who weighed it. The checker never sees whose food it is. */
    public function grade(User $by, Weighing $slip, string $grade, ?string $reason, ?string $photo = null): void
    {
        DB::transaction(function () use ($by, $slip, $grade, $reason, $photo): void {
            $slip = $this->lock($slip);
            match (true) {
                $slip->by_id === $by->id => throw new Wrong('You weighed this yourself. Somebody else gives the grade.'),
                $slip->cancelled_at !== null => throw new Wrong('This slip was cancelled.'),
                $slip->hold_until !== null => throw new Wrong('There is spray or medicine on this food. It stays refused.'),
                $slip->lot !== null => throw new Wrong('This food left already.'),
                $this->locks->why($slip) !== null => throw new Wrong((string) $this->locks->why($slip)),
                $slip->grade !== null && $slip->graded_by_id !== $by->id => throw new Wrong("{$slip->graded_by} gave a grade already."),
                default => null,
            };
            $before = $slip->grade;
            $slip->update([
                'grade' => $grade, 'reason' => in_array($grade, ['A', 'B'], true) ? null : $reason, 'graded_by_id' => $by->id, 'graded_by' => $by->name, 'graded_at' => now(), ...($photo === null ? [] : ['photo_path' => $photo]),
            ]);
            $this->history->record('weight.graded', 'slip', $slip->number, $slip->number, $before === null ? null : ['grade' => $before], array_filter(['grade' => $grade, 'why' => $slip->reason]), actor: $by);
            $this->heard($slip);
        });
    }

    public function keepPhoto(Weighing $slip, string $path): void
    {
        $old = $slip->photo_path;
        $slip->update(['photo_path' => $path]);
        if ($old !== null) {
            Storage::delete($old);
        }
    }

    /** @param array{id?: string, kind: string, now?: float|int|string|null, why: string} $data */
    public function ask(User $by, Weighing $slip, array $data): Change
    {
        return DB::transaction(function () use ($by, $slip, $data): Change {
            $slip = $this->lock($slip);
            match (true) {
                $slip->cancelled_at !== null => throw new Wrong('This slip was cancelled.'),
                $slip->lot !== null && $data['kind'] !== Change::QUESTION => throw new Wrong("This food left already, in the load {$slip->lot}."),
                $data['kind'] !== Change::QUESTION && $this->locks->why($slip) !== null => throw new Wrong((string) $this->locks->why($slip)),
                Change::where('number', $slip->number)->whereNull('decided_at')->exists() => throw new Wrong('Somebody asked already. The ward manager looks at it.'),
                default => null,
            };
            $now = $data['kind'] === 'weight' ? round((float) ($data['now'] ?? 0), 2) : null;
            if ($now !== null && $now === (float) $slip->net) {
                throw new Wrong('This is the same weight.');
            }
            $change = Change::create([
                ...(isset($data['id']) ? ['id' => $data['id']] : []), 'number' => $slip->number, 'area_path' => $slip->area_path, 'kind' => $data['kind'], 'was' => $slip->net, 'now' => $now, 'reason' => $data['why'],
                'asked_by_id' => $by->id, 'asked_by' => $by->name,
            ]);
            $this->history->record('weight.asked', 'slip', $slip->number, $slip->number, after: array_filter(['what' => $data['kind'], 'was' => (float) $slip->net, 'now' => $now, 'why' => $data['why']]), actor: $by);
            $this->heard($slip);

            return $change;
        });
    }

    /** Always two people: who asks never decides, and who weighed never decides either. */
    public function decide(User $by, Change $change, bool $yes, ?string $answer): void
    {
        DB::transaction(function () use ($by, $change, $yes, $answer): void {
            $change = Change::whereKey($change->id)->lockForUpdate()->firstOrFail();
            $slip = $this->lock(Weighing::numbered($change->number) ?? throw new Wrong('This slip is not there any more.'));
            match (true) {
                $change->decided_at !== null => throw new Wrong("{$change->decided_by} decided already."),
                $change->asked_by_id === $by->id || $this->access->sameSide($by, $change->asked_by_id, 'weights.correct', $slip->area) => throw new Wrong('You asked for this yourself. Somebody else decides.'),
                $slip->by_id === $by->id => throw new Wrong('You weighed this yourself. Somebody else decides.'),
                $yes && $slip->lot !== null && $change->kind !== Change::QUESTION => throw new Wrong("This food left already, in the load {$slip->lot}."),
                $yes && $change->kind !== Change::QUESTION && $this->locks->why($slip) !== null => throw new Wrong((string) $this->locks->why($slip)),
                default => null,
            };
            $change->update(['accepted' => $yes, 'answer' => $answer, 'decided_by' => $this->access->signature($by, 'weights.correct', $slip->area), 'decided_at' => now()]);
            if ($yes && $change->kind === 'weight') {
                $slip->update(['net' => $change->now]);
            } elseif ($yes && $change->kind === 'cancel') {
                $slip->update(['cancelled_at' => now()]);
            }
            $this->history->record($yes ? 'weight.corrected' : 'weight.kept', 'slip', $slip->number, $slip->number, ['net' => (float) $change->was], array_filter(['what' => $change->kind, 'net' => $change->now === null ? null : (float) $change->now, 'answer' => $answer]), actor: $by);
            $this->heard($slip);
        });
    }

    /** Everything of one product and grade that waits at one place leaves together. */
    public function load(User $by, Area $ward, ?Point $point, string $product, string $grade): Lot
    {
        return DB::transaction(function () use ($by, $ward, $point, $product, $grade): Lot {
            $slips = Weighing::query()->where('area_path', $ward->path)->where('point_id', $point?->id)->where('weighed_on', '>=', today()->subDays(self::LOT_DAYS)->toDateString())
                ->where('product', $product)->where('grade', $grade)->whereNull('lot')->whereNull('cancelled_at')->orderBy('number')->lockForUpdate()->get();
            $first = $slips->first() ?? throw new Wrong('There is nothing to load. Was it loaded already?');
            $asked = Change::whereIn('number', $slips->modelKeys())->whereNull('decided_at')->where('kind', '!=', Change::QUESTION)->value('number');
            if ($asked !== null) {
                throw new Wrong("First decide about slip {$asked}. Somebody says that its weight is wrong.");
            }
            $lot = Lot::create([
                'number' => 'L'.Weighing::newNumber(today()), 'area_id' => $ward->id, 'area_path' => $ward->path, 'point_id' => $point?->id, 'product' => $product, 'name' => $first->name, 'picture' => $first->picture, 'unit' => $first->unit,
                'grade' => $grade, 'net' => $slips->sum(fn (Weighing $one) => (float) $one->net), 'slips' => $slips->count(), 'farms' => $slips->pluck('farmer_id')->unique()->count(), 'by_name' => $by->name,
            ]);
            Weighing::query()->whereIn('number', $slips->modelKeys())->where('weighed_on', '>=', today()->subDays(self::LOT_DAYS)->toDateString())->update(['lot' => $lot->number]);
            $this->history->record('lot.made', 'lot', $lot->number, $lot->number, after: ['what' => $lot->name['en'], 'net' => (float) $lot->net, 'farms' => $lot->farms], actor: $by);
            DB::table('farmers')->whereIn('id', $slips->pluck('farmer_id')->unique())->update(['updated_at' => now()]);
            // In the same transaction, so that a load is never at the market twice or not at all.
            event(new LotMade($lot, $point?->name));

            return $lot;
        });
    }

    /** The slips of the double belong to the same person. */
    public function move(Farmer $from, Farmer $to): void
    {
        DB::table('weighings')->where('farmer_id', $from->id)->update(['farmer_id' => $to->id]);
    }

    /**
     * The last slips of each farmer, in two queries for any number of farmers.
     *
     * @param  list<string>  $farmers
     * @return array<string, list<array<string, mixed>>>
     */
    public function of(array $farmers, int $last = 5): array
    {
        if ($farmers === []) {
            return [];
        }
        $all = [];
        $rows = Weighing::query()->fromRaw(
            '(SELECT s.* FROM unnest(?::uuid[]) AS who(id) CROSS JOIN LATERAL (SELECT * FROM weighings WHERE farmer_id = who.id AND weighed_on > ? ORDER BY weighed_on DESC, weighed_at DESC LIMIT ?) s) AS weighings',
            ['{'.implode(',', $farmers).'}', today()->subMonths(6)->toDateString(), $last],
        )->get();
        $asked = Change::whereIn('number', $rows->modelKeys())->whereNull('decided_at')->pluck('number')->flip();
        foreach ($rows as $one) {
            $all[$one->farmer_id][] = [...$one->toPage(), 'asked' => isset($asked[$one->number])];
        }

        return $all;
    }

    private function lock(Weighing $slip): Weighing
    {
        return Weighing::query()->where('number', $slip->number)->where('weighed_on', $slip->weighed_on->toDateString())->lockForUpdate()->firstOrFail();
    }

    /** @param array<string, mixed> $after */
    private function note(string $action, User $by, Weighing $slip, Farmer $farmer, array $after): void
    {
        $this->history->record($action, 'farmer', $farmer->id, $farmer->number, after: ['slip' => $slip->number, ...$after], actor: $by);
        $this->heard($slip);
    }

    /** The phones of this ward hear about it with the farmer, and the day is counted again. */
    private function heard(Weighing $slip): void
    {
        DB::table('farmers')->where('id', $slip->farmer_id)->update(['updated_at' => now()]);
        CountWeights::dispatch($slip->area_id, $slip->weighed_on->toDateString())->delay(20)->afterCommit();
    }
}
