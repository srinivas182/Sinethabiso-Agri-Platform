<?php

namespace Modules\Distribution;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Crops;
use Modules\Farmers\Farmer;
use Modules\Messages;
use Modules\Nursery\Batch;
use Modules\Nursery\Growing;
use Modules\Nursery\Nursery;
use Modules\Nursery\Plan;

/** From the wish of a farmer to the plant in her field: share, drive, hand over, plant, and count what died. */
class Giving
{
    public const PROOFS = ['card', 'sign', 'other', 'staff'];

    public const DEATHS = ['dry', 'insects', 'sick', 'cold', 'animals', 'other'];

    /** Wishes up to so many weeks ahead are shared now. */
    public const WEEKS = 3;

    public function __construct(private readonly History $history, private readonly Things $things, private readonly Growing $growing, private readonly ModuleManager $modules) {}

    /** One wish for one thing and one week. Writing it again changes the number. */
    public function wish(User $by, Farmer $farmer, string $thing, string $day, int $asked, ?string $id = null): Wish
    {
        if (! isset($this->things->all()[$thing])) {
            throw new Wrong('This is not given any more. Choose something else.');
        }
        $week = Plan::monday(Carbon::parse($day));

        return DB::transaction(function () use ($by, $farmer, $thing, $week, $asked, $id): Wish {
            $wish = Wish::query()->where(['farmer_id' => $farmer->id, 'thing' => $thing, 'week' => $week->toDateString(), 'state' => 'open'])->lockForUpdate()->first();
            $wish === null
                ? $wish = Wish::create([...($id === null ? [] : ['id' => $id]), 'farmer_id' => $farmer->id, 'area_id' => $farmer->area_id, 'area_path' => $farmer->area_path, 'thing' => $thing, 'week' => $week, 'asked' => $asked, 'by_name' => $by->name])
                : $wish->update(['asked' => $asked, 'by_name' => $by->name]);
            $this->note('wish.written', $by, $farmer, ['what' => $this->things->get($thing)['name'], 'how many' => $asked]);

            return $wish;
        });
    }

    public function unwish(User $by, Wish $wish): void
    {
        DB::transaction(function () use ($by, $wish): void {
            if (Wish::whereKey($wish->id)->where('state', 'open')->update(['state' => 'gone', 'updated_at' => now()]) === 0) {
                throw new Wrong('The plants are shared out already.');
            }
            $this->note('wish.gone', $by, $wish->farmer, ['what' => $this->things->get($wish->thing)['name']]);
        });
    }

    /** The ward manager looked at the wishes. Now the nursery plans for them. */
    public function agree(User $by, Area $ward, string $thing, string $week, int $plants): void
    {
        [$kind, $id] = Things::split($thing);
        if ($kind !== 'crop') {
            throw new Wrong('The nursery plans only plants.');
        }
        $this->growing->need($by, $ward, Crops\Crop::findOrFail($id), $week, $plants);
    }

    /** How much of a thing a nursery can still promise. Batches that get old first go first. */
    public function there(Nursery $nursery, string $thing): int
    {
        return array_sum(array_column($this->sources($nursery, $thing), 'left'));
    }

    /** @return list<array{batch: string|null, left: int}> */
    private function sources(Nursery $nursery, string $thing): array
    {
        [$kind, $id] = Things::split($thing);
        if (! Str::isUuid($id)) {
            return [];
        }
        if ($kind === 'goods') {
            $left = (int) DB::table('goods_stock')->where(['nursery_id' => $nursery->id, 'goods_id' => $id])->value('left');
            $promised = (int) DB::table('allotments')->where(['nursery_id' => $nursery->id, 'thing' => $thing, 'state' => 'set'])->sum('amount');

            return [['batch' => null, 'left' => max(0, $left - $promised)]];
        }
        $rows = DB::select("SELECT b.id, b.alive - coalesce(sum(a.amount), 0) AS n FROM batches b LEFT JOIN allotments a ON a.batch_id = b.id AND a.state = 'set'
            WHERE b.nursery_id = ? AND b.crop_id = ? AND b.state = 'ready' AND b.old_on >= ? GROUP BY b.id ORDER BY b.old_on, b.id", [$nursery->id, $id, today()->toDateString()]);

        $free = [];
        foreach ($rows as $one) {
            if ($one->n > 0) {
                $free[] = ['batch' => (string) $one->id, 'left' => (int) $one->n];
            }
        }

        return $free;
    }

    private function waiting(Nursery $nursery, string $thing): Builder
    {
        return DB::table('wishes')->where('area_path', 'like', $nursery->area_path.'%')->where('thing', $thing)->where('state', 'open')->where('week', '<=', today()->addWeeks(self::WEEKS)->toDateString());
    }

    /**
     * What sharing would do now. Nothing changes.
     *
     * @return array{there: int, asked: int, farmers: int, most: int|null, full: int, wards: list<array{id: string, name: string, farmers: int, asked: int, gets: int}>}
     */
    public function look(Nursery $nursery, string $thing): array
    {
        $there = $this->there($nursery, $thing);
        $rows = $this->waiting($nursery, $thing)->orderBy('week')->orderBy('created_at')->orderBy('id')->get(['id', 'area_id', 'asked']);
        $fair = Share::fair($rows->pluck('asked', 'id')->all(), $there, $this->things->get($thing)['step']);
        $names = DB::table('areas')->whereIn('id', $rows->pluck('area_id')->unique())->pluck('name', 'id');
        $wards = [];
        $full = 0;
        foreach ($rows as $one) {
            $wards[$one->area_id] ??= ['id' => $one->area_id, 'name' => $names[$one->area_id], 'farmers' => 0, 'asked' => 0, 'gets' => 0];
            $wards[$one->area_id]['farmers']++;
            $wards[$one->area_id]['asked'] += $one->asked;
            $wards[$one->area_id]['gets'] += $fair['shares'][$one->id];
            $full += (int) ($fair['shares'][$one->id] === $one->asked);
        }
        usort($wards, fn (array $one, array $other): int => strnatcmp($one['name'], $other['name']));

        return ['there' => $there, 'asked' => (int) $rows->sum('asked'), 'farmers' => $rows->count(), 'most' => $fair['most'], 'full' => $full, 'wards' => $wards];
    }

    /** @return array{farmers: int, amount: int} */
    public function share(User $by, Nursery $nursery, string $thing): array
    {
        return DB::transaction(function () use ($by, $nursery, $thing): array {
            // Two people never promise the same plant.
            Nursery::whereKey($nursery->id)->lockForUpdate()->firstOrFail();
            $sources = $this->sources($nursery, $thing);
            $rows = $this->waiting($nursery, $thing)->orderBy('week')->orderBy('created_at')->orderBy('id')->lockForUpdate()->get(['id', 'farmer_id', 'area_id', 'area_path', 'asked']);
            $shares = Share::fair($rows->pluck('asked', 'id')->all(), array_sum(array_column($sources, 'left')), $this->things->get($thing)['step'])['shares'];
            $lines = $done = [];
            $n = 0;
            foreach ($rows as $one) {
                $left = $shares[$one->id];
                if ($left === 0) {
                    continue;
                }
                $done[] = $one->id;
                while ($left > 0 && isset($sources[$n])) {
                    $take = min($left, $sources[$n]['left']);
                    if ($take > 0) {
                        $lines[] = ['id' => (string) Str::uuid7(), 'wish_id' => $one->id, 'farmer_id' => $one->farmer_id, 'area_id' => $one->area_id, 'area_path' => $one->area_path, 'nursery_id' => $nursery->id, 'thing' => $thing, 'batch_id' => $sources[$n]['batch'], 'amount' => $take, 'state' => 'set', 'created_at' => now(), 'updated_at' => now()];
                        $sources[$n]['left'] -= $take;
                        $left -= $take;
                    }
                    $n += (int) ($sources[$n]['left'] === 0);
                }
            }
            if ($lines === []) {
                throw new Wrong('There is nothing to share now.');
            }
            foreach (array_chunk($lines, 1000) as $some) {
                DB::table('allotments')->insert($some);
            }
            foreach (array_chunk($done, 5000) as $some) {
                DB::table('wishes')->whereIn('id', $some)->update(['state' => 'set', 'updated_at' => now()]);
            }
            $amount = array_sum(array_column($lines, 'amount'));
            $this->history->record('plants.shared', 'nursery', $nursery->id, $nursery->name, after: ['what' => $this->things->get($thing)['name'], 'how many' => $amount, 'farmers' => count($done)], actor: $by);
            $this->heardAll(array_values(array_unique(array_column($lines, 'farmer_id'))), array_values(array_unique(array_column($lines, 'area_id'))));

            return ['farmers' => count($done), 'amount' => $amount];
        });
    }

    /** Somebody sees a mistake before the car leaves: everything that has no car yet goes back to the wishes. */
    public function undo(User $by, Nursery $nursery, string $thing): int
    {
        return DB::transaction(function () use ($by, $nursery, $thing): int {
            $rows = DB::table('allotments')->where(['nursery_id' => $nursery->id, 'thing' => $thing, 'state' => 'set'])->whereNull('stop_id')->whereNotNull('farmer_id')->lockForUpdate()->get(['id', 'wish_id', 'farmer_id', 'area_id']);
            if ($rows->isEmpty()) {
                throw new Wrong('Nothing waits here any more.');
            }
            foreach ($rows->chunk(5000) as $some) {
                DB::table('allotments')->whereIn('id', $some->pluck('id'))->delete();
                DB::table('wishes')->whereIn('id', $some->pluck('wish_id')->filter())->update(['state' => 'open', 'updated_at' => now()]);
            }
            $this->history->record('plants.unshared', 'nursery', $nursery->id, $nursery->name, after: ['what' => $this->things->get($thing)['name'], 'farmers' => $rows->count()], actor: $by);
            $this->heardAll($rows->pluck('farmer_id')->unique()->values()->all(), $rows->pluck('area_id')->unique()->values()->all());

            return $rows->count();
        });
    }

    /** Plants for another nursery. They go with a car like everything else. */
    public function send(User $by, Nursery $from, Nursery $to, string $thing, int $amount): void
    {
        DB::transaction(function () use ($by, $from, $to, $thing, $amount): void {
            Nursery::whereKey($from->id)->lockForUpdate()->firstOrFail();
            if ($from->id === $to->id || Things::split($thing)[0] !== 'crop') {
                throw new Wrong('Choose another nursery, and plants.');
            }
            $sources = $this->sources($from, $thing);
            if (array_sum(array_column($sources, 'left')) < $amount) {
                throw new Wrong('Only '.array_sum(array_column($sources, 'left')).' plants are free here.');
            }
            foreach ($sources as $one) {
                $take = min($amount, $one['left']);
                if ($take > 0) {
                    Allotment::create(['to_nursery_id' => $to->id, 'area_id' => $to->area_id, 'area_path' => $to->area_path, 'nursery_id' => $from->id, 'thing' => $thing, 'batch_id' => $one['batch'], 'amount' => $take]);
                    $amount -= $take;
                }
            }
            $this->history->record('plants.sent', 'nursery', $from->id, $from->name, after: ['to' => $to->name, 'what' => $this->things->get($thing)['name']], actor: $by);
        });
    }

    /**
     * @param  array{day: string, driver: string, car?: string|null, tell?: bool, stops: list<array{area?: string|null, nursery?: string|null, place: string, time?: string|null}>}  $data
     */
    public function plan(User $by, Nursery $nursery, array $data): Trip
    {
        $trip = DB::transaction(function () use ($by, $nursery, $data): Trip {
            Nursery::whereKey($nursery->id)->lockForUpdate()->firstOrFail();
            $trip = Trip::create(['nursery_id' => $nursery->id, 'area_path' => $nursery->area_path, 'driver_id' => $data['driver'], 'day' => $data['day'], 'car' => $data['car'] ?? null, 'by_name' => $by->name]);
            foreach ($data['stops'] as $turn => $one) {
                $stop = Stop::create(['trip_id' => $trip->id, 'turn' => $turn + 1, 'area_id' => $one['area'] ?? null, 'to_nursery_id' => $one['nursery'] ?? null, 'place' => $one['place'], 'at_time' => $one['time'] ?? null]);
                $taken = DB::table('allotments')->where('nursery_id', $nursery->id)->where('state', 'set')->whereNull('stop_id')
                    ->when($stop->to_nursery_id !== null, fn (Builder $query) => $query->where('to_nursery_id', $stop->to_nursery_id), fn (Builder $query) => $query->where('area_id', $stop->area_id)->whereNotNull('farmer_id'))
                    ->update(['stop_id' => $stop->id, 'updated_at' => now()]);
                if ($taken === 0) {
                    throw new Wrong("Nothing waits for {$stop->place} any more. Look at the list again.");
                }
                DB::table('farmers')->whereIn('id', DB::table('allotments')->where('stop_id', $stop->id)->select('farmer_id'))->update(['updated_at' => now()]);
            }
            $this->history->record('trip.planned', 'trip', $trip->id, $trip->day->toDateString(), after: ['stops' => count($data['stops']), 'driver' => $trip->driver->name], actor: $by);

            return $trip;
        });
        if ($data['tell'] ?? true) {
            $this->tell($by, $trip->load('stops.area'));
        }

        return $trip;
    }

    /** An SMS for who gets something at each stop. Without SMS the field officer tells them. */
    private function tell(User $by, Trip $trip): void
    {
        if (! $this->modules->isOn('messages')) {
            return;
        }
        $messages = app(Messages\Messages::class);
        $ready = collect($messages->topics())->firstWhere('key', 'seedlings')['texts'] ?? [];
        foreach ($trip->stops as $stop) {
            if ($stop->area === null) {
                continue;
            }
            $texts = [];
            foreach ($ready as $language => $words) {
                $texts[$language] = strtr($words, ['[day]' => $trip->day->copy()->locale($language)->isoFormat('dddd D MMMM').($stop->at_time === null ? '' : ", {$stop->at_time}"), '[place]' => $stop->place]);
            }
            $this->write($messages, $by, $stop->area, $texts, "stop:{$stop->id}");
        }
    }

    /** @param array<string, string> $texts */
    private function write(Messages\Messages $messages, ?User $by, Area $area, array $texts, string $about): void
    {
        try {
            $messages->write($by, $area, ['topic' => 'seedlings', 'farms' => [], 'texts' => $texts, 'urgent' => false, 'at' => null], $about);
        } catch (Messages\Wrong $wrong) {
            Log::info('No message about plants', ['about' => $about, 'why' => $wrong->getMessage()]);
        }
    }

    public function cancel(User $by, Trip $trip): void
    {
        DB::transaction(function () use ($by, $trip): void {
            $trip = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            if ($trip->state !== 'planned') {
                throw new Wrong('The car is on its way already.');
            }
            $stops = $trip->stops()->pluck('id');
            DB::table('farmers')->whereIn('id', DB::table('allotments')->whereIn('stop_id', $stops)->select('farmer_id'))->update(['updated_at' => now()]);
            DB::table('allotments')->whereIn('stop_id', $stops)->update(['stop_id' => null, 'updated_at' => now()]);
            $this->history->record('trip.cancelled', 'trip', $trip->id, $trip->day->toDateString(), actor: $by);
            $trip->delete();
        });
    }

    /** The driver counted one thing into the car. */
    public function load(User $by, Trip $trip, string $key, int $amount): void
    {
        DB::transaction(function () use ($by, $trip, $key, $amount): void {
            $trip = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            if ($trip->state === 'done') {
                throw new Wrong('This trip is finished.');
            }
            $trip->update(['state' => 'driving', 'loaded' => [...$trip->loaded, $key => $amount]]);
            $this->history->record('trip.loaded', 'trip', $trip->id, $trip->day->toDateString(), after: ['how many' => $amount], actor: $by);
        });
    }

    /**
     * One person took her plants. What is broken is gone, and nobody asks her for it.
     *
     * @param  array{got: int, broken?: int, proof: string, name?: string|null, sign?: string|null}  $data
     */
    public function give(User $by, Allotment $one, array $data, ?Carbon $at = null): void
    {
        DB::transaction(function () use ($by, $one, $data, $at): void {
            $one = Allotment::with(['farmer', 'batch', 'toNursery'])->whereKey($one->id)->lockForUpdate()->firstOrFail();
            if ($one->state === 'given') {
                throw new Wrong('This was handed over already.');
            }
            $broken = $data['broken'] ?? 0;
            if ($one->amount < $data['got'] + $broken) {
                throw new Wrong("There were {$one->amount} for this person.");
            }
            $one->update([
                'state' => 'given', 'got' => $data['got'], 'broken' => $broken, 'proof' => $data['proof'], 'proof_name' => $data['name'] ?? null, 'sign' => $data['sign'] ?? null, 'given_at' => $at ?? now(), 'given_by' => $by->name,
            ]);
            $where = $one->farmer->number ?? $one->toNursery->name ?? '';
            if ($one->batch !== null) {
                $this->growing->leave($by, $one->batch, $data['got'] + $broken, $where);
            } else {
                DB::table('goods_stock')->where(['nursery_id' => $one->nursery_id, 'goods_id' => Things::split($one->thing)[1]])->decrement('left', $data['got'] + $broken);
            }
            if ($one->toNursery !== null && $one->batch !== null && $data['got'] > 0) {
                $this->growing->arrive($by, $one->batch->refresh(), $one->toNursery, $data['got']);
            }
            DB::table('wishes')->where('id', $one->wish_id)->update(['state' => 'done', 'updated_at' => now()]);
            if ($one->farmer !== null) {
                $this->note('plants.given', $by, $one->farmer, ['what' => $this->things->get($one->thing)['name'], 'how many' => $data['got'], ...($broken > 0 ? ['broken' => $broken] : []), 'proof' => $data['proof']]);
            } else {
                $this->history->record('plants.arrived', 'nursery', $one->nursery_id, $where, after: ['how many' => $data['got']], actor: $by);
            }
        });
    }

    /** The car goes on. Who did not come keeps the wish, and the plants drive back. */
    public function leaveStop(User $by, Stop $stop): int
    {
        return DB::transaction(function () use ($by, $stop): int {
            $stop = Stop::with('trip')->whereKey($stop->id)->lockForUpdate()->firstOrFail();
            if ($stop->done_at !== null) {
                throw new Wrong('This stop is finished already.');
            }
            $stop->update(['done_at' => now()]);
            $rows = DB::table('allotments')->where('stop_id', $stop->id)->where('state', 'set')->get(['id', 'wish_id', 'farmer_id', 'area_id']);
            DB::table('allotments')->whereIn('id', $rows->pluck('id'))->update(['state' => 'back', 'updated_at' => now()]);
            DB::table('wishes')->whereIn('id', $rows->pluck('wish_id')->filter())->where('state', 'set')->update(['state' => 'open', 'updated_at' => now()]);
            $this->heardAll($rows->pluck('farmer_id')->filter()->unique()->values()->all(), $rows->pluck('area_id')->unique()->values()->all());
            if (! Stop::where('trip_id', $stop->trip_id)->whereNull('done_at')->exists()) {
                $stop->trip->update(['state' => 'done', 'done_at' => now()]);
            }
            $this->history->record('trip.stop-done', 'trip', $stop->trip_id, $stop->place, after: ['did not come' => $rows->count()], actor: $by);

            return $rows->count();
        });
    }

    /** They stand in the field now. From here the plant is followed as a planting. */
    public function planted(User $by, Allotment $one, Carbon $day, ?string $planting = null): void
    {
        DB::transaction(function () use ($by, $one, $day, $planting): void {
            $one = Allotment::with(['farmer', 'batch'])->whereKey($one->id)->lockForUpdate()->firstOrFail();
            [$kind, $crop] = Things::split($one->thing);
            if ($one->farmer === null || $one->state !== 'given' || $kind !== 'crop') {
                throw new Wrong('These plants are not there yet.');
            }
            if ($one->planted_on !== null) {
                throw new Wrong('This was written down already.');
            }
            $made = $this->modules->isOn('crops') ? app(Crops\Farm::class)->plant($by, $one->farmer, Crops\Crop::findOrFail($crop), [
                ...($planting === null ? [] : ['id' => $planting]), 'variety' => $one->batch?->variety, 'planted_on' => $day->toDateString(), 'plants' => max(1, (int) $one->got),
            ]) : null;
            $one->update(['planted_on' => $day, 'planting_id' => $made?->id]);
            $this->note('plants.planted', $by, $one->farmer, ['what' => $this->things->get($one->thing)['name']]);
        });
    }

    /** What died in the first weeks. The nursery learns from it, and the farm expects less. */
    public function died(User $by, Allotment $one, int $plants, string $why): void
    {
        DB::transaction(function () use ($by, $one, $plants, $why): void {
            $one = Allotment::with('farmer')->whereKey($one->id)->lockForUpdate()->firstOrFail();
            if ($one->farmer === null || $one->state !== 'given') {
                throw new Wrong('These plants are not there yet.');
            }
            if ($plants > (int) $one->got) {
                throw new Wrong("There were only {$one->got}.");
            }
            $one->update(['died' => $plants, 'died_why' => $plants === 0 ? null : $why]);
            $planting = $one->planting_id === null ? null : Crops\Planting::with(['crop', 'farmer'])->find($one->planting_id);
            if ($planting !== null && $one->got > 0) {
                app(Crops\Farm::class)->change($by, $planting, ['lost' => (int) round($plants / $one->got * 100)]);
            }
            $this->note('plants.died', $by, $one->farmer, ['what' => $this->things->get($one->thing)['name'], 'how many' => $plants]);
        });
    }

    /**
     * The nursery stopped these plants. Promises are taken back, and who has them already hears it.
     *
     * @param  list<string>  $batches
     */
    public function stopped(User $by, array $batches): void
    {
        $set = DB::table('allotments')->whereIn('batch_id', $batches)->where('state', 'set')->get(['id', 'wish_id', 'farmer_id', 'area_id']);
        DB::table('allotments')->whereIn('id', $set->pluck('id'))->update(['state' => 'back', 'updated_at' => now()]);
        DB::table('wishes')->whereIn('id', $set->pluck('wish_id')->filter())->where('state', 'set')->update(['state' => 'open', 'updated_at' => now()]);
        $given = DB::table('allotments')->whereIn('batch_id', $batches)->where('state', 'given')->whereNotNull('farmer_id')->get(['farmer_id', 'area_id', 'batch_id']);
        $all = $set->concat($given);
        $this->heardAll($all->pluck('farmer_id')->filter()->unique()->values()->all(), $all->pluck('area_id')->unique()->values()->all());
        if ($given->isEmpty() || ! $this->modules->isOn('messages')) {
            return;
        }
        $messages = app(Messages\Messages::class);
        $things = DB::table('batches')->join('crops', 'crops.id', '=', 'batches.crop_id')->whereIn('batches.id', $batches)->selectRaw("batches.id, batches.area_path, crops.name->>'en' AS name")->get()->keyBy('id');
        foreach ($given->pluck('batch_id')->unique() as $batch) {
            $area = Area::where('path', $things[$batch]->area_path)->first();
            if ($area !== null) {
                $texts = ['en' => str_replace('[what]', strtolower($things[$batch]->name), $messages->words('sms.plants-stop'))];
                DB::afterCommit(fn () => $this->write($messages, null, $area, $texts, "batch:{$batch}"));
            }
        }
    }

    /** What the double got belongs to the same person. */
    public function merge(Farmer $from, Farmer $to): void
    {
        foreach (['wishes', 'allotments'] as $table) {
            DB::table($table)->where('farmer_id', $from->id)->update(['farmer_id' => $to->id, 'area_id' => $to->area_id, 'area_path' => $to->area_path]);
        }
        $this->heardAll([], [$from->area_id, $to->area_id]);
    }

    /** @param array<string, mixed> $after */
    private function note(string $action, User $by, Farmer $farmer, array $after): void
    {
        $this->history->record($action, 'farmer', $farmer->id, $farmer->number, after: $after, actor: $by);
        $this->heardAll([$farmer->id], [$farmer->area_id]);
    }

    /**
     * The phones of these wards hear about it with the farmers, and the wards are counted again.
     *
     * @param  list<string>  $farmers
     * @param  list<string>  $areas
     */
    private function heardAll(array $farmers, array $areas): void
    {
        foreach (array_chunk($farmers, 5000) as $some) {
            DB::table('farmers')->whereIn('id', $some)->update(['updated_at' => now()]);
        }
        foreach ($areas as $area) {
            CountGiving::dispatch($area)->delay(20)->afterCommit();
        }
    }
}
