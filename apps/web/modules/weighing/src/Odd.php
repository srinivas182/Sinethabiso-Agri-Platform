<?php

namespace Modules\Weighing;

use Illuminate\Support\Facades\DB;

/** What is not usual at the scale. */
class Odd
{
    /** @return iterable<array<string, mixed>> */
    public function find(): iterable
    {
        $month = today()->startOfMonth();
        foreach (DB::select("SELECT c.asked_by_id, min(c.asked_by) AS asked, c.decided_by, count(*) AS n, (array_agg(a.id))[1] AS area, (array_agg(c.number ORDER BY c.decided_at DESC))[1] AS number FROM weighing_changes c JOIN areas a ON a.path = c.area_path WHERE c.decided_at >= ? AND c.accepted AND c.kind IN ('weight', 'cancel') GROUP BY c.asked_by_id, c.decided_by HAVING count(*) >= 5 ORDER BY n DESC LIMIT 100", [$month]) as $one) {
            yield ['key' => 'pair:'.$one->asked_by_id.':'.md5((string) $one->decided_by).':'.$month->toDateString(), 'picture' => 'scale', 'area' => $one->area, 'kind' => 'slip', 'about' => $one->number, 'href' => null,
                'title' => "{$one->n} slips were changed by the same two people this month: {$one->asked} asked, and {$one->decided_by} said yes.", 'why' => 'In a small ward there may be no other two people. A broken scale is another reason.'];
        }
    }
}
