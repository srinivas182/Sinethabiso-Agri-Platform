<?php

namespace Modules\Weighing;

use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Counts one day of one ward: how much was good, refused or still waits. */
class CountWeights implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public function __construct(private readonly string $ward, private readonly string $day) {}

    public function uniqueId(): string
    {
        return $this->ward.$this->day;
    }

    public function handle(ModuleManager $modules): void
    {
        $ward = $modules->isOn('weighing') ? Area::find($this->ward) : null;
        if ($ward !== null) {
            self::count($ward, $this->day);
        }
    }

    public static function count(Area $ward, string $day): void
    {
        DB::transaction(function () use ($ward, $day): void {
            // Two jobs for one day wait for each other, so that nothing is counted twice.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["weights:{$ward->id}:{$day}"]);
            DB::table('ward_weights')->where('area_id', $ward->id)->where('day', $day)->delete();
            DB::insert(<<<'SQL'
                INSERT INTO ward_weights (area_id, day, area_path, point_id, product, name, picture, unit, good, refused, waiting, slips)
                SELECT area_id, weighed_on, area_path, point_id, product, max(left(name->>'en', 80)), max(picture), unit,
                    coalesce(sum(net) FILTER (WHERE grade IN ('A', 'B', 'C')), 0), coalesce(sum(net) FILTER (WHERE grade = 'refused'), 0), coalesce(sum(net) FILTER (WHERE grade IS NULL), 0), count(*)
                FROM weighings WHERE area_path = ? AND weighed_on = ? AND cancelled_at IS NULL
                GROUP BY area_id, weighed_on, area_path, point_id, product, unit
            SQL, [$ward->path, $day]);
        });
    }
}
