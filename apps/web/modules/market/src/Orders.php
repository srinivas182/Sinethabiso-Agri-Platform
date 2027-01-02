<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\Field\Produce;
use App\Platform\History\History;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Distribution\Share;
use Modules\Weighing\Weighing;

/** From a full basket to a promise. What is promised is taken out of the stock in the same moment. */
class Orders
{
    /** Until this hour a buyer can still order for tomorrow. */
    public const HOUR = 14;

    /** So many days ahead. */
    public const AHEAD = 14;

    /** Orders that come each week are made so many days before. */
    public const EARLY = 2;

    public function __construct(private readonly Stock $stock, private readonly SalePrices $prices, private readonly Buyers $buyers, private readonly Produce $produce, private readonly History $history) {}

    /** The first day that somebody can still order for. */
    public static function first(): Carbon
    {
        $now = Carbon::now((string) config('tshala.zone'));

        return Carbon::parse($now->copy()->addDays($now->hour < self::HOUR ? 1 : 2)->toDateString());
    }

    /**
     * @param  list<array{product: string, grade: string, off?: int, amount: int, price?: int|null, contract?: string, fixed?: int}>  $wants  A contract has its own fixed price
     * @param  bool  $less  For orders that come each week: less is better than nothing
     */
    public function book(?User $by, Buyer $buyer, array $wants, Carbon $day, ?string $note = null, bool $less = false, ?Place $place = null, ?string $ref = null, ?string $name = null): ?Order
    {
        if (! $less && ($day->lt(self::first()) || $day->gt(today()->addDays(self::AHEAD)))) {
            throw new Wrong('Choose another day. For tomorrow you can order until '.self::HOUR.':00.');
        }
        usort($wants, fn (array $one, array $other): int => [$one['product'], $one['grade'], $one['off'] ?? 0] <=> [$other['product'], $other['grade'], $other['off'] ?? 0]);

        return DB::transaction(function () use ($by, $buyer, $wants, $day, $note, $less, $place, $ref, $name): ?Order {
            $buyer = Buyer::whereKey($buyer->id)->lockForUpdate()->firstOrFail();
            if ($buyer->state !== 'open') {
                throw new Wrong($buyer->state === 'asks' ? 'We still look at your shop. You hear from us soon.' : 'You cannot order now. Call us.');
            }
            if ($place !== null && ($place->buyer_id !== $buyer->id || $place->closed_at !== null)) {
                throw new Wrong('Choose where the car must go.');
            }
            $near = $place->area_path ?? $buyer->area_path;
            $free = $this->buyers->free($buyer);
            $number = 'B'.Weighing::newNumber($day);
            $order = Order::create(['number' => $number, 'buyer_id' => $buyer->id, 'area_path' => $near, 'place_id' => $place?->id, 'buyer_ref' => $ref, 'day' => $day, 'cents' => 0, 'note' => $note, 'standing' => $less, 'by_id' => $by?->id, 'by_name' => $by->name ?? $name ?? 'Each week']);
            $sum = $open = 0;
            $prices = $this->prices->today();
            foreach ($wants as $one) {
                $cents = $this->line($order, $one, $near, $less, $prices);
                $sum += $cents;
                // Two people agreed to the contract. The limit is for everything else.
                $open += isset($one['contract']) ? 0 : $cents;
            }
            if ($sum === 0) {
                $order->delete();

                return null;
            }
            if ($open > 0 && $open > $free) {
                throw new Wrong($free <= 0 ? 'You still have to pay for other orders. Pay a bill first, then order again.' : 'This is more than your limit. Now you can order for '.self::rand($free).'.');
            }
            $order->update(['cents' => $sum]);
            $this->history->record('order.booked', 'order', $order->id, $order->number, after: ['buyer' => $buyer->name, 'rand' => round($sum / 100, 2), 'day' => $day->toDateString()], actor: $by);

            event(new Moved($order, 'booked'));

            return $order;
        });
    }

    /**
     * @param  array{product: string, grade: string, off?: int, amount: int, price?: int|null, contract?: string, fixed?: int}  $want
     * @param  array<string, array<string, int>>  $prices
     */
    private function line(Order $order, array $want, string $near, bool $less, array $prices): int
    {
        $off = $want['off'] ?? 0;
        $known = $this->produce->find($want['product']) ?? throw new Wrong('This is not on the list any more. Choose again.');
        $name = strtolower($known['name']['en']);
        $price = $want['fixed'] ?? $this->prices->one($want['product'], $want['grade'], $off, $prices);
        if ($price === null || (isset($want['price']) && $want['price'] !== $price)) {
            if ($less) {
                return 0;
            }
            throw new Wrong("The price of {$name} changed just now. Look again.");
        }
        $taken = $this->stock->take($want['product'], $want['grade'], $off, $want['amount'], $order->day, $near);
        $amount = array_sum(array_column($taken, 'amount'));
        if ($amount < $want['amount'] && ! $less) {
            $unit = $known['unit'] === 'eggs' ? 'eggs' : 'kg';
            throw new Wrong($amount === 0 ? "Somebody was faster. There is no {$name} left for this day." : "Somebody was faster. Only {$amount} {$unit} of {$name} are left for this day.");
        }
        if ($amount === 0) {
            return 0;
        }
        $line = Line::create(['order_id' => $order->id, 'product' => $want['product'], 'name' => $known['name']['en'], 'picture' => $known['picture'], 'unit' => $known['unit'], 'grade' => $want['grade'], 'off' => $off, 'price' => $price, 'asked' => $want['amount'], 'amount' => $amount, 'contract_id' => $want['contract'] ?? null]);
        foreach ($taken as $one) {
            Pick::create(['line_id' => $line->id, 'order_id' => $order->id, ...$one]);
        }

        return $amount * $price;
    }

    public function cancel(?User $by, Order $order, ?string $why): void
    {
        DB::transaction(function () use ($by, $order, $why): void {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->state !== 'booked') {
                throw new Wrong($order->state === 'driving' ? 'The car is on the way already.' : 'This order is finished.');
            }
            $this->stock->back(Pick::query()->where('order_id', $order->id)->get());
            Pick::query()->where('order_id', $order->id)->delete();
            $order->update(['state' => 'gone', 'drive_id' => null]);
            $this->history->record('order.gone', 'order', $order->id, $order->number, reason: $why, actor: $by);
            event(new Moved($order, 'cancelled'));
        });
    }

    /**
     * Each early morning: what buyers want each week. When there is not enough, who wants little gets all,
     * and the others get the same. So it never helps to write down too much.
     *
     * @return int How many orders were made
     */
    public function weekly(?Carbon $day = null): int
    {
        $day ??= today()->addDays(self::EARLY);
        $all = Standing::query()->where('weekday', $day->dayOfWeekIso)->whereNull('ended_at')->where(fn ($query) => $query->whereNull('last_on')->orWhere('last_on', '<', $day->toDateString()))->with('buyer')->orderBy('created_at')->orderBy('id')->get();
        $gets = [];
        foreach ($all->groupBy(fn (Standing $one): string => "{$one->product}|{$one->grade}") as $key => $some) {
            [$product, $grade] = explode('|', (string) $key);
            $there = (int) Offer::query()->where('state', 'open')->where('product', $product)->where('grade', $grade)->where('off', 0)->where('good_until', '>=', $day->toDateString())->sum('left');
            $gets += Share::fair($some->mapWithKeys(fn (Standing $one): array => [$one->id => $one->amount])->all(), $there, 5)['shares'];
        }
        $made = 0;
        foreach ($all->groupBy('buyer_id') as $mine) {
            $buyer = $mine->firstOrFail()->buyer;
            $wants = array_values($mine->filter(fn (Standing $one): bool => $gets[$one->id] > 0)->map(fn (Standing $one): array => ['product' => $one->product, 'grade' => $one->grade, 'amount' => $gets[$one->id]])->all());
            try {
                $order = $wants === [] ? null : $this->book(null, $buyer, $wants, $day, less: true);
                $said = $order === null ? 'There was nothing for '.$day->isoFormat('D MMMM') : ($mine->contains(fn (Standing $one): bool => $gets[$one->id] < $one->amount) ? 'There was not enough for '.$day->isoFormat('D MMMM').'. Everybody got a fair part' : null);
                $made += $order === null ? 0 : 1;
            } catch (Wrong $wrong) {
                Log::info('No weekly order', ['buyer' => $buyer->id, 'why' => $wrong->getMessage()]);
                $said = $wrong->getMessage();
            }
            Standing::whereKey($mine->modelKeys())->update(['last_on' => $day, 'said' => $said]);
        }

        return $made;
    }

    public static function rand(int $cents): string
    {
        return 'R '.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2, ',', ' ');
    }
}
