<?php

namespace Modules\Market;

use Illuminate\Support\Facades\DB;

/** What is not usual at the market. */
class Odd
{
    /** @return iterable<array<string, mixed>> */
    public function find(): iterable
    {
        $month = today()->startOfMonth()->toDateString();
        foreach (DB::select('SELECT c.buyer_id, b.name, b.area_id AS area, count(*) AS n, (SELECT count(*) FROM market_orders o WHERE o.buyer_id = c.buyer_id AND o.state = \'done\' AND o.day >= ?) AS orders, (array_agg(o.number ORDER BY c.created_at DESC))[1] AS number FROM market_claims c JOIN buyers b ON b.id = c.buyer_id JOIN market_orders o ON o.id = c.order_id WHERE c.created_at >= ? GROUP BY c.buyer_id, b.name, b.area_id HAVING count(*) >= 4 LIMIT 100', [$month, $month]) as $one) {
            yield ['key' => "claims:{$one->buyer_id}:{$month}", 'picture' => 'shop', 'area' => $one->area, 'kind' => 'sale', 'about' => $one->number, 'href' => null,
                'title' => "{$one->name} said {$one->n} times this month that food was not good, in {$one->orders} orders.", 'why' => 'The way may be long and hot. Or somebody wants to pay less.'];
        }
        foreach (DB::select("SELECT area_id AS area, min(a.name) AS ward, sum(total) AS n, count(*) AS loads FROM market_offers m JOIN areas a ON a.id = m.area_id WHERE m.state IN ('given', 'thrown') AND m.updated_at >= ? GROUP BY area_id HAVING count(*) >= 5 LIMIT 100", [$month]) as $one) {
            yield ['key' => "waste:{$one->area}:{$month}", 'picture' => 'rotten', 'area' => $one->area, 'kind' => null, 'about' => null, 'href' => '/hq/market/numbers',
                'title' => "{$one->loads} loads from {$one->ward} were not sold this month.", 'why' => 'Everybody may have planted the same. Or the food goes another way.'];
        }
    }
}
