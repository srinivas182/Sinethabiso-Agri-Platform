<?php

namespace Modules\Market;

use App\Platform\People\Area;
use Illuminate\Support\Facades\DB;

/** What waits or goes wrong at the market. */
class Warnings
{
    public function __construct(private readonly SalePrices $prices, private readonly Contracts $contracts) {}

    /** @return iterable<array<string, mixed>> */
    public function find(): iterable
    {
        $nation = Area::nation()->id;
        $one = fn (string $key, string $tone, string $picture, string $title, string $text, string $href, string $right = 'market.write'): array => ['key' => $key, 'kind' => 'market', 'area' => $nation, 'tone' => $tone, 'picture' => $picture, 'title' => $title, 'text' => $text, 'href' => $href, 'right' => $right];
        $old = DB::table('market_offers')->where('state', 'open')->where('left', '>', 0)->where('good_until', '<=', today()->addDay()->toDateString())->count();
        if ($old > 0) {
            yield $one('market:old', 'bad', 'rotten', $old === 1 ? 'One load must be eaten by tomorrow.' : "{$old} loads must be eaten by tomorrow.", 'Make it cheaper, or give it away', '/hq/market');
        }
        $car = Order::query()->where('state', 'booked')->whereNull('drive_id')->where('day', '<=', today()->addDay()->toDateString())->count();
        if ($car > 0) {
            yield $one('market:car', 'bad', 'truck', $car === 1 ? 'One order has no car yet.' : "{$car} orders have no car yet.", 'They must arrive by tomorrow', '/hq/market/orders');
        }
        $now = $this->prices->today();
        $none = DB::table('market_offers')->where('state', 'open')->where('left', '>', 0)->distinct()->get(['product', 'grade'])->filter(fn (object $it): bool => ! isset($now[$it->product][$it->grade]))->count();
        if ($none > 0) {
            yield $one('market:price', 'wait', 'shop', 'Food without a price cannot be sold.', 'Write a price for buyers', '/hq/market/prices');
        }
        $late = DB::table('market_orders')->join('incomes', 'incomes.id', '=', 'market_orders.income_id')->where('incomes.state', 'open')->whereNull('market_orders.paid_at')->where('pay_until', '<', today()->toDateString())->selectRaw('count(*) AS n, coalesce(sum(incomes.cents), 0) AS cents')->first();
        if ((int) $late?->n > 0) {
            yield $one('market:late', 'wait', 'money', 'Buyers are late with '.Orders::rand((int) $late->cents).'.', "{$late->n} bills", '/hq/market/orders?show=late');
        }
        $short = $this->contracts->short();
        if ($short !== null) {
            yield $one("market:short:{$short['week']}", 'wait', 'sun', "In the week of {$short['day']} too little {$short['name']} grows for our contracts.", "{$short['missing']} {$short['unit']} are missing. Ask the wards, or tell the buyer early", '/hq/market/contracts');
        }
        // Who has food that must not be eaten hears it, each one.
        foreach (DB::table('market_picks')->join('market_orders', 'market_orders.id', '=', 'market_picks.order_id')->join('market_offers', 'market_offers.number', '=', 'market_picks.offer')->join('buyer_people', 'buyer_people.buyer_id', '=', 'market_orders.buyer_id')
            ->where('market_offers.state', 'stopped')->where('market_offers.updated_at', '>', now()->subDays(14))->where('market_orders.state', 'done')->distinct()->limit(2000)->get(['buyer_people.user_id', 'market_orders.id', 'market_orders.number', DB::raw("market_offers.name->>'en' AS name"), 'market_offers.why']) as $it) {
            yield ['key' => "recall:{$it->id}", 'kind' => 'market', 'area' => $nation, 'for' => $it->user_id, 'tone' => 'bad', 'picture' => 'rotten', 'title' => 'Do not eat or sell the '.strtolower($it->name)." of order {$it->number}.", 'text' => (string) $it->why, 'href' => "/shop/orders/{$it->id}"];
        }
    }
}
