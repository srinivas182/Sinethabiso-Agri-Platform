<?php

namespace Modules\Budgets;

use Illuminate\Support\Facades\DB;
use Modules\Payments\Warnings as Money;

/** What is not usual about costs. */
class Odd
{
    public function __construct(private readonly Costs $costs) {}

    /** @return iterable<array<string, mixed>> */
    public function find(): iterable
    {
        $limit = $this->costs->alone();
        $month = today()->startOfMonth()->toDateString();
        foreach (DB::select("SELECT by_id, min(by_name) AS who, count(*) AS n, (array_agg(area_id ORDER BY day DESC))[1] AS area, (array_agg(id ORDER BY day DESC))[1] AS id FROM costs WHERE day >= ? AND state = 'agreed' AND agreed_by IS NULL AND cents BETWEEN ? AND ? GROUP BY by_id HAVING count(*) >= 3 ORDER BY n DESC LIMIT 100", [$month, (int) ($limit * 0.9), $limit]) as $one) {
            yield ['key' => "near:{$one->by_id}:{$month}", 'picture' => 'receipt', 'area' => $one->area, 'kind' => 'cost', 'about' => $one->id, 'href' => '/hq/costs?show=all',
                'title' => "{$one->n} costs of {$one->who} are just below ".Money::rand($limit).' this month.', 'why' => 'Up to this amount nobody else looks. Some things simply cost that much.'];
        }
        foreach (DB::select("SELECT day, kind, cents, area_id AS area, count(*) AS n, (array_agg(id ORDER BY created_at DESC))[1] AS id, min(what) AS what FROM costs WHERE day >= ? AND state IN ('agreed', 'asks') AND cents >= 5000 GROUP BY day, kind, cents, area_id HAVING count(*) > 1 ORDER BY cents DESC LIMIT 100", [today()->subDays(60)->toDateString()]) as $one) {
            yield ['key' => "twin:{$one->area}:{$one->day}:{$one->kind}:{$one->cents}", 'picture' => 'receipt', 'area' => $one->area, 'kind' => 'cost', 'about' => $one->id, 'href' => '/hq/costs?show=all',
                'title' => "{$one->what}: ".Money::rand((int) $one->cents)." stands there {$one->n} times on one day.", 'why' => 'Two people may have bought the same. Or one receipt was written down twice.'];
        }
    }
}
