<?php

namespace Modules\Dashboards;

use App\Platform\Field\WardParts;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use Illuminate\Support\Facades\DB;
use Modules\Visits\Rounds;

/** Six by six fields over the farms of a ward. No map of another company, so no farm is told to anybody. */
class WardMap
{
    private const SIZE = 6;

    public function __construct(private readonly WardParts $parts, private readonly ModuleManager $modules) {}

    /** @return array{cells: list<array<string, mixed>>, without: int, km: float} */
    public function of(Area $ward): array
    {
        $cells = [];
        foreach ($this->rows($ward, 'SELECT x, y, count(*) AS n, min(turn) AS turn, mode() WITHIN GROUP (ORDER BY farms->>0) AS farms FROM placed GROUP BY x, y ORDER BY y DESC, x') as $one) {
            $cells[] = ['x' => $one->x, 'y' => $one->y, 'farmers' => $one->n, 'state' => ['help', 'due', 'good'][$one->turn], 'farms' => $one->farms];
        }
        $edge = DB::table('farmers')->where('area_path', 'like', $ward->path.'%')->whereNull('left_at')->whereNull('merged_into')
            ->selectRaw('count(*) FILTER (WHERE latitude IS NULL) AS without, max(latitude) - min(latitude) AS high, max(longitude) - min(longitude) AS wide, avg(latitude) AS middle')->first();
        // One degree is about 111 km, and to the east a little less the further south we are.
        $km = max((float) $edge?->high * 111, (float) $edge?->wide * 111 * cos(deg2rad((float) $edge?->middle)));

        return ['cells' => $cells, 'without' => (int) $edge?->without, 'km' => round($km, 1)];
    }

    /** @return list<array<string, mixed>> */
    public function farmers(Area $ward, string $cell): array
    {
        [$x, $y] = array_map('intval', explode('-', $cell));

        return array_map(fn (object $one): array => [
            'id' => $one->id, 'name' => $one->name, 'face' => $one->face, 'phone' => $one->phone, 'state' => ['help', 'due', 'good'][$one->turn], 'last' => $one->last_on,
            'photo' => $one->photo_path === null ? null : "/hq/farmers/{$one->id}/photo?".substr(md5($one->photo_path), 0, 8),
        ], $this->rows($ward, 'SELECT * FROM placed WHERE x = ? AND y = ? ORDER BY turn, last_on NULLS FIRST, name LIMIT 30', [$x, $y]));
    }

    /**
     * @param  list<int>  $more
     * @return list<object>
     */
    private function rows(Area $ward, string $then, array $more = []): array
    {
        $size = self::SIZE;
        // Without visits nobody is late, and only who asked for help stands out.
        $due = $this->modules->isOn('visits') ? 1 : 2;

        return DB::select(<<<SQL
            WITH here AS (
                SELECT f.id, f.name, f.face, f.phone, f.photo_path, f.farms, f.latitude, f.longitude, r.last_on, CASE
                    WHEN f.id = ANY (?::uuid[]) OR r.last_state = 'help' THEN 0
                    WHEN r.next_on <= ? OR r.last_on IS NULL OR (r.last_on <= ? AND r.next_on IS NULL) THEN {$due} ELSE 2 END AS turn
                FROM farmers f LEFT JOIN farmer_rounds r ON r.farmer_id = f.id WHERE f.area_path LIKE ? AND f.left_at IS NULL AND f.merged_into IS NULL AND f.latitude IS NOT NULL
            ), edge AS (SELECT min(latitude) AS south, max(latitude) AS north, min(longitude) AS west, max(longitude) AS east FROM here),
            placed AS (
                SELECT here.*, CASE WHEN east = west THEN 2 ELSE least({$size} - 1, floor((longitude - west) / (east - west) * {$size}))::int END AS x,
                    CASE WHEN north = south THEN 2 ELSE least({$size} - 1, floor((latitude - south) / (north - south) * {$size}))::int END AS y
                FROM here CROSS JOIN edge
            ) {$then}
        SQL, ['{'.implode(',', array_keys($this->parts->callsFrom($ward))).'}', today()->toDateString(), today()->subDays(Rounds::EVERY)->toDateString(), $ward->path.'%', ...$more]);
    }
}
