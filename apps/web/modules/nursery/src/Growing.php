<?php

namespace Modules\Nursery;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\Area;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Crops\Crop;

/** Everything that changes a nursery: seed, places, and each batch from the plan to the day it may leave. */
class Growing
{
    public const LOSSES = ['dry', 'insects', 'sick', 'cold', 'broken', 'other'];

    public const POINTS = ['roots', 'leaves', 'pests', 'size', 'outside'];

    /** When the officer wants to see it again. */
    private const LOOK_AGAIN = 3;

    public function __construct(private readonly History $history) {}

    public function addNursery(User $by, Area $region, string $name): Nursery
    {
        return DB::transaction(function () use ($by, $region, $name): Nursery {
            $nursery = Nursery::create(['area_id' => $region->id, 'area_path' => $region->path, 'name' => $name]);
            $this->history->record('nursery.added', 'nursery', $nursery->id, $name, after: ['area' => $region->name], actor: $by);

            return $nursery;
        });
    }

    /** @param array{name: string, kind: string, trays?: int|null} $data */
    public function addPlace(User $by, Nursery $nursery, array $data): Place
    {
        return DB::transaction(function () use ($by, $nursery, $data): Place {
            $place = Place::create(['nursery_id' => $nursery->id, ...$data]);
            $this->history->record('nursery.place-added', 'nursery', $nursery->id, $nursery->name, after: ['place' => $place->name, 'trays' => $place->trays], actor: $by);

            return $place;
        });
    }

    public function closePlace(User $by, Place $place): void
    {
        DB::transaction(function () use ($by, $place): void {
            if (Batch::query()->open()->where('place_id', $place->id)->exists()) {
                throw new Wrong('Plants still stand there. Move them first.');
            }
            $place->update(['closed_at' => now()]);
            $this->history->record('nursery.place-closed', 'nursery', $place->nursery_id, $place->nursery->name, before: ['place' => $place->name], actor: $by);
        });
    }

    /** @param array{crop_id: string, variety?: string|null, supplier?: string|null, number: string, seeds: int, percent?: int|null, best_before?: string|null} $data */
    public function addLot(User $by, Nursery $nursery, array $data): SeedLot
    {
        return DB::transaction(function () use ($by, $nursery, $data): SeedLot {
            $lot = SeedLot::create([...$data, 'nursery_id' => $nursery->id, 'left' => $data['seeds'], 'by_name' => $by->name]);
            $this->history->record('seed.came', 'seed-lot', $lot->id, $lot->number, after: ['crop' => $lot->crop->name['en'], 'seeds' => $lot->seeds], actor: $by);

            return $lot;
        });
    }

    /**
     * No more sowing from this seed. When the seed is bad, everything that grew from it stops too, in every place.
     *
     * @return int How many batches were stopped
     */
    public function closeLot(User $by, SeedLot $lot, bool $bad): int
    {
        return DB::transaction(function () use ($by, $lot, $bad): int {
            $lot->update(['closed_at' => now()]);
            $stopped = ! $bad ? 0 : $this->stop($by, Batch::query()->where('seed_lot_id', $lot->id)->where('state', '!=', 'planned')->pluck('id')->all());
            $this->history->record($bad ? 'seed.bad' : 'seed.closed', 'seed-lot', $lot->id, $lot->number, after: $bad ? ['batches stopped' => $stopped] : null, actor: $by);

            return $stopped;
        });
    }

    /** @param array{trays: int, day: string, variety?: string|null, id?: string} $data */
    public function plan(User $by, Nursery $nursery, Crop $crop, array $data): Batch
    {
        $way = Way::where('crop_id', $crop->id)->whereNotNull('published_at')->first() ?? throw new Wrong("The growing times of {$crop->name['en']} are a draft. Somebody who knows nurseries opens them first.");

        return DB::transaction(function () use ($by, $nursery, $crop, $data, $way): Batch {
            $seeds = $data['trays'] * $way->cells;
            $batch = Batch::create([
                ...(isset($data['id']) ? ['id' => $data['id']] : []), 'code' => Batch::newCode(), 'nursery_id' => $nursery->id, 'area_path' => $nursery->area_path, 'crop_id' => $crop->id, 'variety' => $data['variety'] ?? null,
                'state' => 'planned', 'way' => $way->numbers(), ...$this->days($way->numbers(), Carbon::parse($data['day'])), 'trays' => $data['trays'], 'seeds' => $seeds, 'alive' => 0,
            ]);
            $this->history->record('batch.planned', 'batch', $batch->id, $batch->code, after: ['crop' => $crop->name['en'], 'trays' => $batch->trays, 'sow' => $data['day']], actor: $by);

            return $batch;
        });
    }

    /** @param array{lot: string, place: string, trays: int} $data */
    public function sow(User $by, Batch $batch, array $data, Carbon $day): Batch
    {
        return $this->change($batch, function (Batch $batch) use ($by, $data, $day): void {
            if ($batch->state !== 'planned') {
                throw new Wrong('This was sown already.');
            }
            $lot = SeedLot::whereKey($data['lot'])->where('nursery_id', $batch->nursery_id)->whereNull('closed_at')->lockForUpdate()->first();
            if ($lot === null || $lot->crop_id !== $batch->crop_id) {
                throw new Wrong("Choose seed of {$batch->crop->name['en']}.");
            }
            if ($lot->best_before !== null && $lot->best_before->lt($day)) {
                throw new Wrong('This seed is too old. Look at the day on the packet.');
            }
            $seeds = $data['trays'] * $batch->way['cells'];
            if ($seeds > $lot->left) {
                throw new Wrong("Only {$lot->left} seeds are left. That is enough for ".intdiv($lot->left, $batch->way['cells']).' trays.');
            }
            $lot->decrement('left', $seeds);
            // The packet knows better than our list how many come up.
            $way = $lot->percent === null ? $batch->way : [...$batch->way, 'sprout_percent' => $lot->percent];
            $batch->fill(['state' => 'growing', 'sown_on' => $day, ...$this->days($way, $day), 'way' => $way, 'seed_lot_id' => $lot->id, 'variety' => $lot->variety ?? $batch->variety, 'place_id' => $this->place($batch, $data['place'])->id, 'trays' => $data['trays'], 'seeds' => $seeds, 'alive' => $seeds]);
            $this->write($by, 'sow', $day, $batch, ['amount' => $data['trays'], 'words' => $lot->number]);
            $this->history->record('batch.sown', 'batch', $batch->id, $batch->code, after: ['trays' => $data['trays'], 'seed' => $lot->number], actor: $by);
        });
    }

    /** One press for a whole tunnel. */
    public function water(User $by, Place $place, Carbon $day): void
    {
        DB::transaction(function () use ($by, $place, $day): void {
            if ($place->watered_on === null || $day->gt($place->watered_on)) {
                $place->update(['watered_on' => $day]);
            }
            $this->write($by, 'water', $day, null, ['place_id' => $place->id, 'nursery_id' => $place->nursery_id]);
            $this->history->record('nursery.watered', 'nursery', $place->nursery_id, $place->nursery->name, after: ['place' => $place->name], actor: $by);
        });
    }

    public function feed(User $by, Batch $batch, Carbon $day): Batch
    {
        return $this->change($batch, function (Batch $batch) use ($by, $day): void {
            $this->mustGrow($batch);
            $batch->fed_on = $batch->fed_on !== null && $batch->fed_on->gt($day) ? $batch->fed_on : $day;
            $this->write($by, 'feed', $day, $batch);
            $this->note('batch.fed', $by, $batch, []);
        });
    }

    /** The waiting days come from the label. They go along with the plants. */
    public function spray(User $by, Batch $batch, string $name, int $wait, Carbon $day): Batch
    {
        return $this->change($batch, function (Batch $batch) use ($by, $name, $wait, $day): void {
            $this->mustGrow($batch);
            $until = $day->copy()->addDays($wait);
            if ($batch->safe_on === null || $until->gt($batch->safe_on)) {
                $batch->safe_on = $until;
            }
            $this->write($by, 'spray', $day, $batch, ['words' => $name, 'wait_days' => $wait]);
            $this->note('batch.sprayed', $by, $batch, ['spray' => $name, 'waiting days' => $wait]);
        });
    }

    public function count(User $by, Batch $batch, int $alive, Carbon $day): Batch
    {
        return $this->change($batch, function (Batch $batch) use ($by, $alive, $day): void {
            $this->mustGrow($batch);
            if ($alive > $batch->seeds) {
                throw new Wrong("You cannot have more plants than seeds. {$batch->seeds} seeds were sown.");
            }
            $batch->fill(['alive' => $alive, 'counted_on' => $day]);
            $this->write($by, 'count', $day, $batch, ['amount' => $alive]);
            $this->note('batch.counted', $by, $batch, ['plants' => $alive]);
            $this->endWhenEmpty($batch);
        });
    }

    public function move(User $by, Batch $batch, string $place, Carbon $day): Batch
    {
        return $this->change($batch, function (Batch $batch) use ($by, $place, $day): void {
            $this->mustGrow($batch);
            $to = $this->place($batch, $place);
            $batch->place_id = $to->id;
            $this->write($by, 'move', $day, $batch, ['place_id' => $to->id, 'words' => $to->name]);
            $this->note('batch.moved', $by, $batch, ['to' => $to->name]);
        });
    }

    /** Cutting and grafting, one after the other. */
    public function step(User $by, Batch $batch, string $key, ?int $alive, Carbon $day): Batch
    {
        return $this->change($batch, function (Batch $batch) use ($by, $key, $alive, $day): void {
            $this->mustGrow($batch);
            $left = array_values(array_filter($batch->way['steps'] ?? [], fn (array $one): bool => ! in_array($one['key'], $batch->steps_done, true)));
            if (($left[0]['key'] ?? null) !== $key) {
                throw new Wrong(in_array($key, $batch->steps_done, true) ? 'This was done already.' : 'Something else comes first.');
            }
            if ($alive !== null) {
                if ($alive > $batch->alive) {
                    throw new Wrong("There were only {$batch->alive} plants.");
                }
                $batch->fill(['alive' => $alive, 'counted_on' => $day]);
            }
            $batch->steps_done = [...$batch->steps_done, $key];
            $this->write($by, 'step', $day, $batch, ['words' => $left[0]['name'], 'amount' => $alive]);
            $this->note('batch.step', $by, $batch, ['step' => $left[0]['name'], ...($alive === null ? [] : ['plants' => $alive])]);
            $this->endWhenEmpty($batch);
        });
    }

    public function lose(User $by, Batch $batch, int $plants, string $reason, Carbon $day): Batch
    {
        return $this->change($batch, function (Batch $batch) use ($by, $plants, $reason, $day): void {
            $this->mustGrow($batch);
            if ($plants > $batch->alive) {
                throw new Wrong("There are only {$batch->alive} plants.");
            }
            $batch->alive -= $plants;
            $this->write($by, 'lose', $day, $batch, ['amount' => $plants, 'words' => $reason]);
            $this->note('batch.lost', $by, $batch, ['plants' => $plants, 'why' => $reason]);
            $this->endWhenEmpty($batch);
        });
    }

    /**
     * May it leave? Never by a person who worked on it.
     *
     * @param  array{points: array<string, bool>, result: string, note?: string|null, id?: string}  $data
     */
    public function check(User $by, Batch $batch, array $data): string
    {
        $id = $data['id'] ?? (string) Str::uuid7();
        DB::transaction(fn () => $this->checked($by, $batch, $data, $id));

        return $id;
    }

    /** @param array{points: array<string, bool>, result: string, note?: string|null, id?: string} $data */
    private function checked(User $by, Batch $batch, array $data, string $id): void
    {
        $this->change($batch, function (Batch $batch) use ($by, $data, $id): void {
            if (! in_array($batch->state, ['growing', 'ready', 'stopped'], true) || $batch->sown_on === null) {
                throw new Wrong('This batch is not growing.');
            }
            if (DB::table('nursery_diary')->where('batch_id', $batch->id)->where('by_id', $by->id)->exists()) {
                throw new Wrong('You worked on these plants yourself. Another person checks them.');
            }
            $bad = in_array(false, array_map(boolval(...), $data['points']), true);
            if ($data['result'] === 'yes') {
                if ($bad) {
                    throw new Wrong('Something is not good yet. Choose "look again" or "stop".');
                }
                if ($batch->ready_on->copy()->subDays(Batch::LOOK_BEFORE)->isFuture()) {
                    throw new Wrong("It is too early. They are ready around {$batch->ready_on->format('j F')}.");
                }
                if ($batch->counted_on === null) {
                    throw new Wrong('Nobody counted these plants yet. Ask a nursery worker.');
                }
            }
            DB::table('batch_checks')->insert(['id' => $id, 'batch_id' => $batch->id, 'points' => json_encode(array_map(boolval(...), $data['points'])), 'result' => $data['result'], 'note' => $data['note'] ?? null, 'by_id' => $by->id, 'by_name' => $by->name, 'created_at' => now()]);
            $batch->fill(match ($data['result']) {
                'yes' => ['state' => 'ready', 'look_on' => null, 'released_by' => $by->name, 'released_at' => now()],
                'later' => ['state' => 'growing', 'look_on' => today()->addDays(self::LOOK_AGAIN), 'released_by' => null, 'released_at' => null],
                default => ['state' => 'stopped', 'look_on' => null, 'released_by' => null, 'released_at' => null],
            });
            $batch->stopped_at = $data['result'] === 'no' ? now() : null;
            $this->note(['yes' => 'batch.released', 'later' => 'batch.look-again', 'no' => 'batch.stopped'][$data['result']] ?? 'batch.stopped', $by, $batch, array_filter(['why' => $data['note'] ?? null]));
        });
        if ($data['result'] === 'no') {
            $this->stop($by, [$batch->id]);
        }
    }

    /**
     * Stops batches, and what was made of them in other nurseries. Who already has such plants hears it too.
     *
     * @param  list<string>  $batches
     * @return int How many
     */
    private function stop(User $by, array $batches): int
    {
        if ($batches === []) {
            return 0;
        }
        $all = array_column(DB::select('WITH RECURSIVE line AS (SELECT id FROM batches WHERE id = ANY(?::uuid[]) UNION SELECT b.id FROM batches b JOIN line ON b.parent_id = line.id) SELECT id FROM line', ['{'.implode(',', $batches).'}']), 'id');
        Batch::query()->whereIn('id', $all)->whereNull('stopped_at')->update(['stopped_at' => now(), 'updated_at' => now()]);
        Batch::query()->open()->whereIn('id', $all)->where('state', '!=', 'planned')->update(['state' => 'stopped', 'look_on' => null, 'released_by' => null, 'released_at' => null, 'updated_at' => now()]);
        event(new BatchStopped($by, $all));

        return count($all);
    }

    /** Plants that go to farmers or to another nursery. What was carried away is a fact, also when somebody stopped it in between. */
    public function leave(User $by, Batch $batch, int $plants, string $where): Batch
    {
        return $this->change($batch, function (Batch $batch) use ($by, $plants, $where): void {
            $batch->alive = max(0, $batch->alive - $plants);
            $this->write($by, 'leave', today(), $batch, ['amount' => $plants, 'words' => mb_substr($where, 0, 200)]);
            if ($batch->alive === 0 && $batch->state !== 'ended') {
                $batch->fill(['state' => 'ended', 'end_reason' => 'given', 'ended_at' => now()]);
            }
        });
    }

    /** They stand in another nursery now, with the same story and a label of their own. */
    public function arrive(User $by, Batch $from, Nursery $to, int $plants): Batch
    {
        $batch = Batch::create([
            ...$from->only(['crop_id', 'variety', 'seed_lot_id', 'way', 'sow_on', 'sown_on', 'ready_on', 'old_on', 'counted_on', 'fed_on', 'safe_on', 'steps_done', 'released_by', 'released_at', 'stopped_at']),
            'code' => Batch::newCode(), 'parent_id' => $from->id, 'nursery_id' => $to->id, 'area_path' => $to->area_path, 'state' => $from->stopped_at === null ? 'ready' : 'stopped',
            'trays' => (int) max(1, ceil($plants / $from->way['cells'])), 'seeds' => $plants, 'alive' => $plants,
        ]);
        $this->history->record('batch.arrived', 'batch', $batch->id, $batch->code, after: ['from' => $from->code, 'plants' => $plants], actor: $by);

        return $batch;
    }

    public function keepPhoto(string $check, string $path): void
    {
        $old = DB::table('batch_checks')->where('id', $check)->value('photo_path');
        DB::table('batch_checks')->where('id', $check)->update(['photo_path' => $path]);
        Batch::whereKey(DB::table('batch_checks')->where('id', $check)->value('batch_id'))->update(['updated_at' => now()]);
        if ($old !== null) {
            Storage::delete($old);
        }
    }

    /** A plan that is not needed, or plants that are thrown away. */
    public function end(User $by, Batch $batch): Batch
    {
        return $this->change($batch, function (Batch $batch) use ($by): void {
            if ($batch->state === 'ended') {
                throw new Wrong('This batch is finished already.');
            }
            $plan = $batch->state === 'planned';
            $this->note($plan ? 'batch.plan-gone' : 'batch.thrown-away', $by, $batch, $plan ? [] : ['plants' => $batch->alive]);
            $batch->fill(['state' => 'ended', 'end_reason' => $plan ? 'not-needed' : 'thrown', 'ended_at' => now(), 'alive' => 0]);
        });
    }

    /**
     * What an area needs in one week. Zero takes it away.
     */
    public function need(User $by, Area $area, Crop $crop, string $day, int $plants): void
    {
        $week = Plan::monday(Carbon::parse($day))->toDateString();
        DB::transaction(function () use ($by, $area, $crop, $week, $plants): void {
            $plants === 0
                ? DB::table('seedling_needs')->where(['area_id' => $area->id, 'crop_id' => $crop->id, 'week' => $week])->delete()
                : DB::table('seedling_needs')->upsert([['id' => (string) Str::uuid7(), 'area_id' => $area->id, 'area_path' => $area->path, 'crop_id' => $crop->id, 'week' => $week, 'plants' => $plants, 'by_name' => $by->name, 'created_at' => now(), 'updated_at' => now()]], ['area_id', 'crop_id', 'week'], ['plants', 'by_name', 'updated_at']);
            $this->history->record('seedlings.needed', 'area', $area->id, $area->name, after: ['crop' => $crop->name['en'], 'week' => $week, 'plants' => $plants], actor: $by);
        });
    }

    /** @param \Closure(Batch): void $do */
    private function change(Batch $batch, \Closure $do): Batch
    {
        return DB::transaction(function () use ($batch, $do): Batch {
            $batch = Batch::with(['crop', 'nursery'])->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $do($batch);
            $batch->save();

            return $batch;
        });
    }

    private function mustGrow(Batch $batch): void
    {
        if (! in_array($batch->state, ['growing', 'ready', 'stopped'], true)) {
            throw new Wrong($batch->state === 'planned' ? 'Sow it first.' : 'This batch is finished.');
        }
    }

    private function endWhenEmpty(Batch $batch): void
    {
        if ($batch->alive === 0) {
            $batch->fill(['state' => 'ended', 'end_reason' => 'lost', 'ended_at' => now()]);
        }
    }

    private function place(Batch $batch, string $id): Place
    {
        return Place::whereKey($id)->where('nursery_id', $batch->nursery_id)->whereNull('closed_at')->first() ?? throw new Wrong('Choose a place.');
    }

    /**
     * @param  array<string, mixed>  $way
     * @return array{sow_on: Carbon, ready_on: Carbon, old_on: Carbon}
     */
    private function days(array $way, Carbon $sow): array
    {
        $ready = $sow->copy()->addDays($way['ready_days']);

        return ['sow_on' => $sow, 'ready_on' => $ready, 'old_on' => $ready->copy()->addDays($way['hold_days'])];
    }

    /** @param array<string, mixed> $more */
    private function write(User $by, string $kind, Carbon $day, ?Batch $batch, array $more = []): void
    {
        DB::table('nursery_diary')->insert(['id' => (string) Str::uuid7(), 'created_at' => now(), 'nursery_id' => $batch?->nursery_id, 'batch_id' => $batch?->id, 'kind' => $kind, 'on_day' => $day->toDateString(), 'by_id' => $by->id, 'by_name' => $by->name, ...$more]);
    }

    /** @param array<string, mixed> $after */
    private function note(string $action, User $by, Batch $batch, array $after): void
    {
        $this->history->record($action, 'batch', $batch->id, $batch->code, after: $after === [] ? null : $after, actor: $by);
    }
}
