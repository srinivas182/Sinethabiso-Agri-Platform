<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\History\History;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** A car fetches food at some places and brings it to the buyers. */
class Drives
{
    public const PROOFS = ['sign', 'name'];

    public const WHY = ['missing', 'bad', 'other'];

    public function __construct(private readonly History $history, private readonly Bills $bills) {}

    /** @param array{driver: string, day: string, car: string|null, orders: list<string>} $data The orders in the order of the way */
    public function plan(User $by, array $data): Drive
    {
        return DB::transaction(function () use ($by, $data): Drive {
            $orders = Order::query()->whereIn('id', $data['orders'])->where('state', 'booked')->whereNull('drive_id')->where('day', '<=', $data['day'])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($orders->count() !== count($data['orders'])) {
                throw new Wrong('Somebody changed one of these orders. Look again.');
            }
            $drive = Drive::create(['driver_id' => $data['driver'], 'day' => $data['day'], 'car' => $data['car'], 'by_name' => $by->name]);
            foreach ($data['orders'] as $n => $id) {
                $orders[$id]->update(['drive_id' => $drive->id, 'turn' => $n]);
            }
            $this->history->record('drive.planned', 'drive', $drive->id, $drive->driver->name, after: ['day' => $data['day'], 'orders' => $orders->count()], actor: $by);

            return $drive;
        });
    }

    public function cancel(User $by, Drive $drive): void
    {
        DB::transaction(function () use ($by, $drive): void {
            $drive = $this->lock($drive);
            if ($drive->state !== 'planned') {
                throw new Wrong('The car is on the way already.');
            }
            Order::query()->where('drive_id', $drive->id)->update(['drive_id' => null, 'turn' => 0]);
            $drive->delete();
            $this->history->record('drive.gone', 'drive', $drive->id, $drive->driver->name, actor: $by);
        });
    }

    /**
     * What to fetch: one line for each load, place after place.
     *
     * @return list<array<string, mixed>>
     */
    public function loads(Drive $drive): array
    {
        $rows = DB::table('market_picks')->join('market_orders', 'market_orders.id', '=', 'market_picks.order_id')->join('market_offers', 'market_offers.number', '=', 'market_picks.offer')->join('areas', 'areas.id', '=', 'market_offers.area_id')
            ->where('market_orders.drive_id', $drive->id)->groupBy('market_offers.number', 'areas.name')
            ->selectRaw("market_offers.number, areas.name AS ward, market_offers.place, market_offers.name->>'en' AS name, market_offers.picture, market_offers.unit, market_offers.grade, sum(market_picks.amount) AS amount")
            ->orderBy('areas.name')->orderBy('place')->orderByRaw("market_offers.name->>'en'")->orderBy('market_offers.number')->get();

        return array_values($rows->map(fn (object $one): array => ['number' => $one->number, 'ward' => $one->ward, 'place' => $one->place, 'name' => $one->name, 'picture' => $one->picture, 'unit' => $one->unit, 'grade' => $one->grade, 'amount' => (int) $one->amount, 'has' => $drive->loaded[$one->number] ?? null])->all());
    }

    public function load(User $by, Drive $drive, string $offer, int $amount): void
    {
        DB::transaction(function () use ($by, $drive, $offer, $amount): void {
            $drive = $this->lock($drive);
            if ($drive->state === 'done') {
                throw new Wrong('This car is finished.');
            }
            $there = (int) Pick::query()->where('offer', $offer)->whereIn('order_id', $drive->orders()->select('id'))->sum('amount');
            if ($there === 0) {
                throw new Wrong('This does not go with this car. Leave it there.');
            }
            $drive->update(['state' => 'driving', 'loaded' => [...$drive->loaded, $offer => min($amount, $there)]]);
            foreach (Order::query()->where('drive_id', $drive->id)->where('state', 'booked')->orderBy('id')->get() as $order) {
                $order->update(['state' => 'driving']);
                event(new Moved($order, 'on the way'));
            }
            if ($amount < $there) {
                $this->history->record('drive.less', 'drive', $drive->id, $offer, after: ['there should be' => $there, 'there is' => $amount], actor: $by);
            }
        });
    }

    /**
     * The buyer has it. Only what the buyer takes is on the bill.
     *
     * @param  array{lines: list<array{id: string, got: int, why?: string|null}>, proof: string, name: string|null, sign: string|null}  $data
     */
    public function hand(User $by, Order $order, array $data, ?Carbon $at = null): void
    {
        DB::transaction(function () use ($by, $order, $data, $at): void {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            match (true) {
                $order->state === 'done' => throw new Wrong('The buyer has this already.'),
                $order->state === 'gone' => throw new Wrong('The buyer does not want this any more.'),
                $order->drive_id === null => throw new Wrong('This is not in a car.'),
                default => null,
            };
            $said = array_column($data['lines'], null, 'id');
            foreach ($order->lines()->with('picks.from')->get() as $line) {
                $got = min($line->amount, max(0, (int) ($said[$line->id]['got'] ?? $line->amount)));
                $why = $got < $line->amount ? ($said[$line->id]['why'] ?? 'other') : $line->why;
                $line->update(['got' => $got, 'why' => $why]);
                $left = $got;
                foreach ($line->picks as $one) {
                    $some = min($left, $one->amount);
                    $left -= $some;
                    $one->update(['got' => $some]);
                    Sums::add($one->from->area_id, $one->from->area_path, $one->from->product, $order->gift ? ['given' => $some, 'refused' => $one->amount - $some] : ['sold' => $some, 'refused' => $one->amount - $some, 'cents' => $some * $line->price, 'cost' => $some * $one->from->cost]);
                }
            }
            $order->update(['state' => 'done', 'proof' => $data['proof'], 'taken_by' => $data['name'], 'sign' => $data['sign'], 'done_at' => $at === null || $at->isFuture() ? now() : $at]);
            $this->bills->write($by, $order);
            $this->history->record('order.done', 'order', $order->id, $order->number, after: ['rand' => round($order->due / 100, 2), 'taken by' => $data['name']], actor: $by);
            $this->finish($order->drive_id);
            event(new Moved($order, 'delivered'));
        });
    }

    /** The door was closed. The food comes back, and the order waits for another car. */
    public function closed(User $by, Order $order): void
    {
        DB::transaction(function () use ($by, $order): void {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->state !== 'driving' || $order->drive_id === null) {
                throw new Wrong('This is not on the way.');
            }
            $drive = $order->drive_id;
            $order->update(['state' => 'booked', 'drive_id' => null, 'turn' => 0]);
            $this->history->record('order.closed-door', 'order', $order->id, $order->number, actor: $by);
            event(new Moved($order, 'nobody there'));
            $this->finish($drive);
        });
    }

    private function finish(?string $drive): void
    {
        if ($drive !== null && ! Order::query()->where('drive_id', $drive)->whereIn('state', ['booked', 'driving'])->exists()) {
            Drive::whereKey($drive)->update(['state' => 'done', 'done_at' => now(), 'updated_at' => now()]);
        }
    }

    private function lock(Drive $drive): Drive
    {
        return Drive::with('driver')->whereKey($drive->id)->lockForUpdate()->firstOrFail();
    }
}
