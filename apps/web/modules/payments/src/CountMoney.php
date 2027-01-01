<?php

namespace Modules\Payments;

use App\Platform\Modules\ModuleManager;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Counts the money of one ward, so that the nation is a small sum. */
class CountMoney implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public function __construct(private readonly string $ward) {}

    public function uniqueId(): string
    {
        return $this->ward;
    }

    public function handle(ModuleManager $modules): void
    {
        if ($modules->isOn('payments')) {
            self::count($this->ward);
        }
    }

    public static function count(string $ward): void
    {
        // Not the calendar: in January nobody wants to see an empty page.
        $month = now()->subDays(30);
        $year = now()->subYear();
        DB::insert(<<<'SQL'
            INSERT INTO ward_money (area_id, area_path, owed, owed_farmers, no_price, oldest, no_way, on_way, month, year, failed, failed_farmers, back, counted_at)
            SELECT a.id, a.path, s.owed, s.farmers, s.no_price, s.oldest, n.no_way, p.on_way, p.month, p.year, p.failed, p.failed_farmers, b.back, now()
            FROM areas a
            CROSS JOIN LATERAL (
                SELECT coalesce(sum(round(w.net * c.cents)), 0) AS owed, count(DISTINCT w.farmer_id) AS farmers, count(*) FILTER (WHERE c.cents IS NULL) AS no_price, min(w.weighed_on) AS oldest, array_agg(DISTINCT w.farmer_id) AS who
                FROM weighings w LEFT JOIN LATERAL (SELECT cents FROM prices WHERE state = 'agreed' AND product = w.product AND prices.grade = w.grade AND from_on <= w.weighed_on ORDER BY from_on DESC, agreed_at DESC LIMIT 1) c ON true
                WHERE w.area_path = a.path AND w.weighed_on >= ? AND w.grade IN ('A', 'B', 'C') AND w.cancelled_at IS NULL AND NOT EXISTS (SELECT 1 FROM paid_slips WHERE slip = w.number AND paid_slips.weighed_on = w.weighed_on)
            ) s
            CROSS JOIN LATERAL (SELECT count(*) AS no_way FROM unnest(s.who) AS f(id) WHERE f.id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM pay_ways WHERE farmer_id = f.id AND state = 'agreed')) n
            CROSS JOIN LATERAL (
                SELECT coalesce(sum(net) FILTER (WHERE state IN ('ready', 'sent')), 0) AS on_way, coalesce(sum(net) FILTER (WHERE state = 'paid' AND done_at >= ?), 0) AS month, coalesce(sum(net) FILTER (WHERE state = 'paid' AND done_at >= ?), 0) AS year,
                    coalesce(sum(net) FILTER (WHERE state = 'failed' AND done_at > ?), 0) AS failed, count(DISTINCT farmer_id) FILTER (WHERE state = 'failed' AND done_at > ?) AS failed_farmers
                FROM payments WHERE payments.area_path = a.path AND made_on >= ?
            ) p
            CROSS JOIN LATERAL (SELECT coalesce(sum("left"), 0) AS back FROM pay_backs WHERE pay_backs.area_path = a.path AND state = 'agreed') b
            WHERE a.id = ?
            ON CONFLICT (area_id) DO UPDATE SET area_path = excluded.area_path, owed = excluded.owed, owed_farmers = excluded.owed_farmers, no_price = excluded.no_price, oldest = excluded.oldest, no_way = excluded.no_way, on_way = excluded.on_way,
                month = excluded.month, year = excluded.year, failed = excluded.failed, failed_farmers = excluded.failed_farmers, back = excluded.back, counted_at = excluded.counted_at
        SQL, [today()->subDays(Money::DAYS)->toDateString(), $month, $year, now()->subDays(30), now()->subDays(30), $year->copy()->subDays(60)->toDateString(), $ward]);
    }
}
