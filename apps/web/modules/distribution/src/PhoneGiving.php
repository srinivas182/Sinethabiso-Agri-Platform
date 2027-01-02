<?php

namespace Modules\Distribution;

use App\Models\User;
use App\Platform\People\Access;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Crops\Crop;
use Modules\Farmers\Farmer;

/** What the field app sends and gets: the day of a driver, and the plants of a farmer. */
class PhoneGiving
{
    public function __construct(private readonly Giving $giving, private readonly Access $access, private readonly Things $things) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function do(string $about, User $me, array $data, Carbon $at): array
    {
        [$clean, $wrong] = Answers::check($about, $data);
        if ($clean === null) {
            return $this->refused((string) $wrong);
        }
        $id = fn (string $key): ?string => Str::isUuid($data[$key] ?? null) ? $data[$key] : null;
        try {
            if ($about === 'wish' || $about === 'unwish' || $about === 'planted' || $about === 'died') {
                return $this->farm($about, $me, $clean, $id);
            }
            $trip = Trip::query()->whereKey($id('trip'))->where('driver_id', $me->id)->first();
            if ($trip === null) {
                return $this->refused('This trip has another driver now.');
            }
            if ($about === 'load') {
                $this->giving->load($me, $trip, $clean['thing'], (int) $clean['amount']);
            }
            if ($about === 'give') {
                $one = Allotment::query()->whereKey($id('allotment'))->whereIn('stop_id', $trip->stops()->select('id'))->first();
                if ($one === null) {
                    return $this->refused('This is not on your trip any more.');
                }
                $this->giving->give($me, $one, ['got' => (int) $clean['got'], 'broken' => (int) ($clean['broken'] ?? 0), 'proof' => $clean['proof'], 'name' => $clean['name'] ?? null, 'sign' => $clean['sign'] ?? null], $at);
            }
            if ($about === 'stop') {
                $stop = $trip->stops()->whereKey($id('stop'))->first();
                if ($stop === null) {
                    return $this->refused('This is not on your trip any more.');
                }
                $this->giving->leaveStop($me, $stop);
            }
        } catch (Wrong $wrong) {
            return $this->refused($wrong->getMessage());
        }

        return ['status' => 'done'];
    }

    /**
     * @param  array<string, mixed>  $clean
     * @param  Closure(string): (string|null)  $id
     * @return array<string, mixed>
     */
    private function farm(string $about, User $me, array $clean, Closure $id): array
    {
        $farmer = Farmer::with('area')->find($id('farmer'));
        if ($farmer?->merged_into !== null) {
            $farmer = Farmer::with('area')->find($farmer->merged_into);
        }
        if ($farmer === null || ! $this->access->may($me, 'farmers.write', $farmer->area)) {
            return $this->refused('This farmer is not in your ward any more.');
        }
        if ($about === 'wish') {
            if (Wish::whereKey($id('id'))->exists()) {
                return $this->refused('This was sent before.');
            }
            $this->giving->wish($me, $farmer, $clean['thing'], $clean['week'], (int) $clean['asked'], $id('id'));

            return ['status' => 'done'];
        }
        if ($about === 'unwish') {
            $wish = Wish::with('farmer')->where('farmer_id', $farmer->id)->find($id('wish'));
            $wish !== null && $this->giving->unwish($me, $wish);

            return ['status' => 'done'];
        }
        $one = Allotment::where('farmer_id', $farmer->id)->find($id('allotment'));
        if ($one === null) {
            return $this->refused('These plants are not there any more.');
        }
        $about === 'planted' ? $this->giving->planted($me, $one, Carbon::parse($clean['day'])->min(today()), $id('planting')) : $this->giving->died($me, $one, (int) $clean['plants'], $clean['why'] ?? 'other');

        return ['status' => 'done'];
    }

    /**
     * What can be wished for. For officers.
     *
     * @return array{string, Closure(): mixed}
     */
    public function things(User $me): array
    {
        $value = $this->access->where($me, 'farmers.write') === [] ? null : array_values($this->things->all());

        return [md5((string) json_encode($value)), fn () => $value];
    }

    /**
     * The trips of a driver, from yesterday on. Only names and numbers of who gets something, and after the trip they leave the phone.
     *
     * @return array{string, Closure(): mixed}
     */
    public function trips(User $me): array
    {
        $trips = $this->access->where($me, 'deliveries.write') === [] ? new Collection : Trip::query()->where('driver_id', $me->id)->where('state', '!=', 'done')->whereBetween('day', [today()->subDays(3)->toDateString(), today()->addDays(7)->toDateString()])
            ->with(['nursery', 'stops.area', 'stops.toNursery', 'stops.allotments' => fn ($query) => $query->whereIn('state', ['set', 'given'])->orderBy('id'), 'stops.allotments.farmer', 'stops.allotments.batch'])->orderBy('day')->limit(10)->get();
        $value = $this->access->where($me, 'deliveries.write') === [] ? null : $trips->map(fn (Trip $one): array => $this->trip($one))->all();

        return [md5((string) json_encode($value)), fn () => $value];
    }

    /** @return array<string, mixed> */
    public function trip(Trip $one): array
    {
        return [
            'id' => $one->id, 'day' => $one->day->toDateString(), 'car' => $one->car, 'state' => $one->state, 'from' => $one->nursery->name, 'loaded' => (object) $one->loaded,
            'stops' => $one->stops->map(fn (Stop $stop): array => [
                'id' => $stop->id, 'place' => $stop->place, 'time' => $stop->at_time, 'ward' => $stop->area->name ?? $stop->toNursery->name ?? '', 'done' => $stop->done_at !== null,
                'people' => $stop->allotments->map(function (Allotment $it): array {
                    $thing = $this->things->get($it->thing);

                    return [
                        'id' => $it->id, 'farmer' => $it->farmer?->id, 'name' => $it->farmer->name ?? 'The nursery', 'number' => $it->farmer?->number, 'phone' => $it->farmer?->phone, 'face' => $it->farmer->face ?? 0,
                        // One line in the car for each batch, because one batch may be stopped and another not.
                        'load' => $it->batch->code ?? $it->thing, 'what' => $thing['name'], 'picture' => $thing['picture'], 'unit' => $thing['unit'], 'cells' => $it->batch?->way['cells'], 'amount' => $it->amount, 'got' => $it->state === 'given' ? $it->got : null, 'stopped' => $it->batch?->stopped_at !== null,
                    ];
                })->all(),
            ])->all(),
        ];
    }

    /**
     * What farmers asked for and got.
     *
     * @param  list<string>  $farmers
     * @return array<string, array{wishes: list<array<string, mixed>>, plants: list<array<string, mixed>>}>
     */
    public function of(array $farmers): array
    {
        $wishes = Wish::query()->whereIn('farmer_id', $farmers)->where('state', 'open')->orderBy('week')->get()->groupBy('farmer_id');
        $plants = Allotment::query()->whereIn('farmer_id', $farmers)->whereIn('state', ['set', 'given'])->where('created_at', '>', now()->subDays(120))->with(['batch', 'stop.trip'])->orderByDesc('created_at')->orderBy('id')->limit(20 * max(1, count($farmers)))->get()->groupBy('farmer_id');
        $all = [];
        foreach ($farmers as $id) {
            if (! isset($wishes[$id]) && ! isset($plants[$id])) {
                continue;
            }
            $all[$id] = [
                'wishes' => array_values(($wishes[$id] ?? collect())->map(fn (Wish $one): array => ['id' => $one->id, 'thing' => $one->thing, 'week' => $one->week->toDateString(), 'asked' => $one->asked])->all()),
                'plants' => array_values(($plants[$id] ?? collect())->take(8)->map(fn (Allotment $one): array => $this->small($one))->all()),
            ];
        }

        return $all;
    }

    /**
     * What a farmer hears who asks about seedlings: what comes, when and where.
     *
     * @return list<array{picture: string, key: string, blanks: array<string, string>}>
     */
    public function told(string $farmer, string $language): array
    {
        $names = Crop::query()->pluck('name', 'id');
        $lines = [];
        foreach ($this->of([$farmer])[$farmer]['plants'] ?? [] as $one) {
            if ($one['state'] === 'set' && ! $one['stopped'] && count($lines) < 2) {
                $name = $names[substr($one['thing'], 5)][$language] ?? $one['name'];
                $day = $one['day'] === null ? null : Carbon::parse($one['day'])->locale($language)->isoFormat('dddd D MMMM').($one['time'] === null ? '' : ", {$one['time']}");
                $lines[] = ['picture' => $one['picture'], 'key' => $day === null ? 'farmer.ask.plants-wait' : 'farmer.ask.plants-come', 'blanks' => ['n' => (string) $one['amount'], 'name' => $name, 'day' => (string) $day, 'place' => (string) $one['place']]];
            }
        }

        return $lines;
    }

    /** @return array<string, mixed> */
    public function small(Allotment $one): array
    {
        $thing = $this->things->get($one->thing);

        return [
            'id' => $one->id, 'thing' => $one->thing, 'name' => $thing['name'], 'picture' => $thing['picture'], 'unit' => $thing['unit'], 'amount' => $one->got ?? $one->amount, 'state' => $one->state, 'code' => $one->batch?->code,
            'day' => $one->given_at?->toDateString() ?? $one->stop?->trip->day->toDateString(), 'place' => $one->stop?->place, 'time' => $one->stop?->at_time, 'planted' => $one->planted_on?->toDateString(), 'died' => $one->died,
            // Seedlings wait only some days for the field.
            'before' => $one->batch?->old_on->toDateString(), 'stopped' => $one->batch?->stopped_at !== null, 'plant' => $one->batch_id !== null,
        ];
    }

    /** @return array{status: string, message: string} */
    private function refused(string $message): array
    {
        return ['status' => 'refused', 'message' => $message];
    }
}
