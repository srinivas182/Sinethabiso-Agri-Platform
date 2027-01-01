<?php

namespace Modules\Distribution;

use App\Platform\Modules\ModuleManager;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Counts one ward: what was asked, shared and given in the last half year. */
class CountGiving implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public const DAYS = 180;

    public function __construct(private readonly string $ward) {}

    public function uniqueId(): string
    {
        return $this->ward;
    }

    public function handle(ModuleManager $modules): void
    {
        if ($modules->isOn('distribution')) {
            self::count($this->ward);
        }
    }

    public static function count(string $ward): void
    {
        DB::transaction(function () use ($ward): void {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["giving:{$ward}"]);
            DB::table('ward_giving')->where('area_id', $ward)->delete();
            $from = now()->subDays(self::DAYS);
            DB::insert(<<<'SQL'
                INSERT INTO ward_giving (area_id, area_path, thing, asked, waits, ready, given, farmers, planted, died)
                SELECT areas.id, areas.path, thing, sum(asked), sum(waits), sum(ready), sum(given), sum(farmers), sum(planted), sum(died) FROM (
                    SELECT thing, sum(asked) FILTER (WHERE state <> 'gone') AS asked, sum(asked) FILTER (WHERE state = 'open') AS waits, 0 AS ready, 0 AS given, 0 AS farmers, 0 AS planted, 0 AS died
                    FROM wishes WHERE area_path = (SELECT path FROM areas WHERE id = ?) AND created_at > ? GROUP BY thing
                    UNION ALL
                    SELECT thing, 0, 0, sum(amount) FILTER (WHERE state = 'set'), sum(got) FILTER (WHERE state = 'given'), count(DISTINCT farmer_id) FILTER (WHERE state = 'given'), sum(got) FILTER (WHERE planted_on IS NOT NULL), sum(died)
                    FROM allotments WHERE area_id = ? AND created_at > ? AND farmer_id IS NOT NULL GROUP BY thing
                ) every JOIN areas ON areas.id = ? GROUP BY areas.id, areas.path, thing
                HAVING sum(asked) > 0 OR sum(given) > 0 OR sum(ready) > 0
            SQL, [$ward, $from, $ward, $from, $ward]);
        });
    }
}
