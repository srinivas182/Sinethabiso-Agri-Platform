<?php

namespace Modules\Payments;

use App\Platform\People\Area;
use Illuminate\Support\Facades\DB;

/** What is not usual about the money of farmers. */
class Odd
{
    /** @return iterable<array<string, mixed>> */
    public function find(): iterable
    {
        foreach (DB::select("SELECT hash, count(DISTINCT farmer_id) AS n, min(last) AS last, (array_agg(id ORDER BY created_at DESC))[1] AS id, (array_agg(area_id ORDER BY created_at DESC))[1] AS area FROM pay_ways WHERE state = 'agreed' GROUP BY hash HAVING count(DISTINCT farmer_id) >= ? ORDER BY n DESC LIMIT 100", [Ways::SHARED]) as $one) {
            yield ['key' => 'shared:'.substr($one->hash, 0, 24), 'picture' => 'bank', 'area' => $one->area, 'kind' => 'way', 'about' => $one->id, 'href' => null,
                'title' => "{$one->n} farmers get their money on one account, ending with {$one->last}.", 'why' => 'A family often shares an account. A stranger who collects money does it too.'];
        }
        $nation = Area::nation()->id;
        foreach (DB::select("SELECT * FROM (SELECT id, product, grade, cents, from_on, lag(cents) OVER (PARTITION BY product, grade ORDER BY from_on, agreed_at) AS was FROM prices WHERE state = 'agreed') AS x WHERE was > 0 AND abs(cents - was) * 100 >= was * 40 AND from_on >= ? AND grade = 'A' LIMIT 50", [today()->subDays(90)->toDateString()]) as $one) {
            yield ['key' => "price:{$one->id}", 'picture' => 'money', 'area' => $nation, 'kind' => null, 'about' => null, 'href' => '/hq/money/prices',
                'title' => 'A price went from '.Warnings::rand((int) $one->was).' to '.Warnings::rand((int) $one->cents).' in one step.', 'why' => 'Prices often move with the season. A wrong number moves them too.'];
        }
    }
}
