<?php

namespace Modules\Distribution;

use App\Models\User;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Support\Facades\DB;
use Modules\Nursery\Plan;

/** What goes wrong between the nursery and the field. */
class Warnings
{
    /** Of a hundred plants so many may die in the first weeks before somebody looks at the nursery. */
    private const TOO_MANY = 20;

    /** So many days a ward is reminded of bad plants. */
    public const REMIND = 14;

    public function __construct(private readonly Access $access) {}

    /** @return iterable<array<string, mixed>> */
    public function find(): iterable
    {
        foreach (DB::table('trips')->join('nurseries', 'nurseries.id', '=', 'trips.nursery_id')->where('trips.state', '!=', 'done')->where('day', '<', today()->toDateString())->groupBy('nurseries.id', 'nurseries.name', 'nurseries.area_id')->selectRaw('nurseries.id, nurseries.name, nurseries.area_id, count(*) AS n')->get() as $one) {
            yield ['key' => "trip:{$one->id}", 'kind' => 'nursery', 'area' => $one->area_id, 'tone' => 'bad', 'picture' => 'truck', 'title' => $one->n === 1 ? "A car of {$one->name} did not say that it is done." : "{$one->n} cars of {$one->name} did not say that they are done.", 'text' => 'Call the driver', 'href' => "/hq/giving/trips?nursery={$one->id}", 'right' => 'nursery.plan'];
        }
        // Plants may leave, people wait for them, and nobody shared them out.
        foreach (DB::select("SELECT n.id, n.name, n.area_id, count(DISTINCT w.thing) AS things FROM nurseries n JOIN wishes w ON w.area_path ~>=~ n.area_path AND w.area_path ~<~ (rtrim(n.area_path, '/') || '0') AND w.state = 'open' AND w.week <= ?
            WHERE n.closed_at IS NULL AND EXISTS (SELECT 1 FROM batches b WHERE b.nursery_id = n.id AND b.state = 'ready' AND b.released_at < ? AND 'crop:' || b.crop_id = w.thing AND b.alive > (SELECT coalesce(sum(amount), 0) FROM allotments a WHERE a.batch_id = b.id AND a.state = 'set'))
            GROUP BY n.id, n.name, n.area_id", [today()->addWeek()->toDateString(), now()->subDay()]) as $one) {
            yield ['key' => "share:{$one->id}", 'kind' => 'nursery', 'area' => $one->area_id, 'tone' => 'wait', 'picture' => 'tray', 'title' => "Plants wait in {$one->name}, and farmers wait for them.", 'text' => 'Share them out', 'href' => "/hq/giving?nursery={$one->id}", 'right' => 'nursery.plan'];
        }
        foreach (DB::table('allotments')->join('batches', 'batches.id', '=', 'allotments.batch_id')->join('areas', 'areas.id', '=', 'allotments.area_id')->where('allotments.state', 'given')->whereNotNull('farmer_id')->where('stopped_at', '>', now()->subDays(self::REMIND))->groupBy('areas.id', 'areas.name')->selectRaw('areas.id, areas.name, count(DISTINCT farmer_id) AS n')->get() as $one) {
            yield ['key' => "bad-plants:{$one->id}", 'kind' => 'help', 'area' => $one->id, 'tone' => 'bad', 'picture' => 'tray', 'title' => $one->n === 1 ? "One farmer in {$one->name} has plants that were stopped." : "{$one->n} farmers in {$one->name} have plants that were stopped.", 'text' => 'Go to them today', 'href' => "/hq/giving/wishes?ward={$one->id}"];
        }
        foreach (DB::table('allotments')->join('batches', 'batches.id', '=', 'allotments.batch_id')->join('nurseries', 'nurseries.id', '=', 'batches.nursery_id')->whereNotNull('died')->where('given_at', '>', now()->subDays(60))->groupBy('batches.id', 'batches.code', 'nurseries.name', 'nurseries.area_id')
            ->havingRaw('count(*) >= 3 AND sum(died) * 100 > sum(got) * ?', [self::TOO_MANY])->selectRaw('batches.id, batches.code, nurseries.name, nurseries.area_id, sum(died) * 100 / sum(got) AS part')->get() as $one) {
            yield ['key' => "died:{$one->id}", 'kind' => 'nursery', 'area' => $one->area_id, 'tone' => 'bad', 'picture' => 'dry', 'title' => "{$one->part} of 100 plants of {$one->code} died at the farmers.", 'text' => "From {$one->name}. Look at what was different", 'href' => "/hq/giving/batch/{$one->id}", 'right' => 'nursery.plan'];
        }
    }

    /** @return list<array<string, mixed>> */
    public function ward(User $me, Area $ward): array
    {
        if (! $this->access->may($me, 'jobs.give', $ward)) {
            return [];
        }
        $open = count($this->unsent($ward));

        return $open === 0 ? [] : [['picture' => 'tray', 'tone' => 'wait', 'title' => $open === 1 ? 'Farmers wish for plants' : "Farmers wish for {$open} kinds of plants", 'text' => 'Look, and send it to the nursery', 'href' => "/hq/giving/wishes?ward={$ward->id}"]];
    }

    /**
     * Wishes of a ward that the nursery does not know yet, by crop and week.
     *
     * @return list<object>
     */
    public function unsent(Area $ward, bool $all = false): array
    {
        return DB::select("SELECT w.thing, w.week, sum(w.asked)::bigint AS asked, count(*) AS farmers, coalesce(max(n.plants), 0) AS known FROM wishes w
            LEFT JOIN seedling_needs n ON n.area_id = w.area_id AND n.week = w.week AND 'crop:' || n.crop_id = w.thing
            WHERE w.area_path = ? AND w.state = 'open' AND w.week >= ? AND w.thing LIKE 'crop:%' GROUP BY w.thing, w.week".($all ? '' : ' HAVING sum(w.asked) > coalesce(max(n.plants), 0)').' ORDER BY w.week, w.thing', [$ward->path, Plan::monday()->toDateString()]);
    }
}
