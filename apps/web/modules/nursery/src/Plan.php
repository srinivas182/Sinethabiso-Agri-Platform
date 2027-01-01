<?php

namespace Modules\Nursery;

use App\Platform\People\Area;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What must be sown, and when, so that every ward has its seedlings in the right week.
 *
 * The needs of the wards come week by week. Each need takes from the batches that are good in that week, the oldest first.
 * What is missing becomes a sowing: seeds for the ones that do not come up, whole trays, and the day counted back.
 */
class Plan
{
    /** Of a hundred plants that came up, so many are still good at the end. */
    public const STAY = 0.95;

    public const WEEKS = 16;

    /** How many plants of a batch we count on, the same as Batch::counted(). */
    private const COUNTED = "CASE WHEN state = 'ready' THEN alive WHEN counted_on IS NOT NULL THEN floor(alive * 0.95) ELSE floor(seeds * (way->>'sprout_percent')::int / 100.0 * 0.95) END";

    /** Everything below an area, written so that the index is used for each area. Every path ends with a "/", and "0" is the sign after it. */
    private static function in(string $table): string
    {
        return "{$table}.area_path ~>=~ c.path AND {$table}.area_path ~<~ (rtrim(c.path, '/') || '0')";
    }

    /** @return list<array<string, mixed>> For each crop: what is needed, what is there, what is missing and what to sow */
    public function of(Area $area): array
    {
        return $this->ofMany([$area->id])[$area->id] ?? [];
    }

    /**
     * Five queries, for one region or for all of them.
     *
     * @param  list<string>  $areas
     * @return array<string, list<array<string, mixed>>> By area
     */
    public function ofMany(array $areas): array
    {
        $ids = '{'.implode(',', $areas).'}';
        $needs = $there = $states = [];
        foreach (DB::select('SELECT c.id AS area, n.crop_id, n.week, sum(n.plants)::bigint AS plants FROM areas c JOIN seedling_needs n ON '.self::in('n').' WHERE c.id = ANY(?::uuid[]) AND n.week >= ? GROUP BY c.id, n.crop_id, n.week ORDER BY n.week', [$ids, self::monday()->toDateString()]) as $row) {
            $needs[$row->area][$row->crop_id][] = ['week' => $row->week, 'plants' => (int) $row->plants];
        }
        foreach (DB::select('SELECT c.id AS area, b.crop_id, b.state, b.ready_on, b.old_on, sum('.self::COUNTED.')::bigint AS plants FROM areas c JOIN batches b ON '.self::in('b')." WHERE c.id = ANY(?::uuid[]) AND b.state IN ('planned', 'growing', 'ready') GROUP BY c.id, b.crop_id, b.state, b.ready_on, b.old_on ORDER BY b.old_on", [$ids]) as $row) {
            // Released a few days early is good from today.
            $there[$row->area][$row->crop_id][] = ['from' => $row->state === 'ready' ? min($row->ready_on, today()->toDateString()) : $row->ready_on, 'to' => $row->old_on, 'plants' => (int) $row->plants];
            $states[$row->area][$row->crop_id][$row->state] = ($states[$row->area][$row->crop_id][$row->state] ?? 0) + (int) $row->plants;
        }
        $seeds = [];
        foreach (DB::select('SELECT c.id AS area, l.crop_id, sum(l.left)::bigint AS seeds FROM areas c JOIN nurseries n ON '.self::in('n').' JOIN seed_lots l ON l.nursery_id = n.id WHERE c.id = ANY(?::uuid[]) AND l.closed_at IS NULL AND (l.best_before IS NULL OR l.best_before >= ?) GROUP BY c.id, l.crop_id', [$ids, today()->toDateString()]) as $row) {
            $seeds[$row->area][$row->crop_id] = (int) $row->seeds;
        }
        $ways = Way::query()->with('crop')->get();
        $all = [];
        foreach ($areas as $area) {
            $mine = [];
            foreach ($ways as $way) {
                $crop = $way->crop_id;
                if (! isset($needs[$area][$crop]) && ! isset($there[$area][$crop])) {
                    continue;
                }
                $of = $states[$area][$crop] ?? [];
                $mine[] = [
                    'crop' => $crop, 'name' => $way->crop->name['en'], 'picture' => $way->crop->picture, 'open' => $way->published_at !== null,
                    ...self::match($needs[$area][$crop] ?? [], $there[$area][$crop] ?? [], $way->numbers(), today()),
                    'ready' => $of['ready'] ?? 0, 'grows' => $of['growing'] ?? 0, 'planned' => $of['planned'] ?? 0, 'seeds' => $seeds[$area][$crop] ?? 0,
                ];
            }
            // What must be sown first is first.
            usort($mine, fn (array $one, array $other): int => [$one['sow'][0]['day'] ?? '9', -$one['needed']] <=> [$other['sow'][0]['day'] ?? '9', -$other['needed']]);
            $all[$area] = $mine;
        }

        return $all;
    }

    /**
     * @param  list<array{week: string, plants: int}>  $needs  The first week first
     * @param  list<array{from: string, to: string, plants: int}>  $batches  The one that gets old first is first
     * @param  array<string, mixed>  $way
     * @return array{needed: int, missing: int, gaps: list<array{week: string, plants: int}>, spare: int, over: list<array{from: string, to: string, plants: int}>, weeks: list<array{week: string, plants: int, there: int}>, sow: list<array{week: string, day: string, late: bool, ready: string, trays: int, seeds: int, plants: int}>}
     */
    public static function match(array $needs, array $batches, array $way, Carbon $today): array
    {
        $weeks = $sow = $gaps = [];
        foreach ($needs as $need) {
            $left = $need['plants'];
            $end = Carbon::parse($need['week'])->addDays(6)->toDateString();
            foreach ($batches as $n => $batch) {
                // Good on at least one day of that week.
                if ($left > 0 && $batch['plants'] > 0 && $batch['from'] <= $end && $batch['to'] >= $need['week']) {
                    $take = min($left, $batch['plants']);
                    $batches[$n]['plants'] -= $take;
                    $left -= $take;
                }
            }
            $weeks[] = ['week' => $need['week'], 'plants' => $need['plants'], 'there' => $need['plants'] - $left];
            if ($left > 0) {
                $gaps[] = ['week' => $need['week'], 'plants' => $left];
            }
        }
        foreach ($gaps as $gap) {
            $left = $gap['plants'];
            $day = Carbon::parse($gap['week'])->subDays($way['ready_days']);
            $late = $day->lt($today);
            if ($late) {
                // What comes too late for that week is on its way already. Nobody sows it a second time.
                foreach ($batches as $n => $batch) {
                    if ($left > 0 && $batch['plants'] > 0 && $batch['from'] > $gap['week']) {
                        $take = min($left, $batch['plants']);
                        $batches[$n]['plants'] -= $take;
                        $left -= $take;
                    }
                }
            }
            if ($left > 0) {
                $trays = (int) max(1, ceil($left / ($way['sprout_percent'] / 100 * self::STAY) / $way['cells']));
                $start = $late ? $today->copy() : $day;
                $sow[] = ['week' => $gap['week'], 'day' => $start->toDateString(), 'late' => $late, 'ready' => $start->copy()->addDays($way['ready_days'])->toDateString(), 'trays' => $trays, 'seeds' => $trays * $way['cells'], 'plants' => $left];
            }
        }

        return ['needed' => array_sum(array_column($needs, 'plants')), 'missing' => array_sum(array_column($gaps, 'plants')), 'gaps' => $gaps, 'spare' => array_sum(array_column($batches, 'plants')), 'over' => array_values(array_filter($batches, fn (array $one): bool => $one['plants'] > 0)), 'weeks' => $weeks, 'sow' => $sow];
    }

    /**
     * Who has too many can help who has too few, when the plants are good in that week.
     *
     * @param  array<string, list<array<string, mixed>>>  $areas  As from ofMany
     * @return list<array{crop: string, from: string, to: string, week: string, plants: int}> The biggest first
     */
    public static function helps(array $areas): array
    {
        $over = $helps = [];
        foreach ($areas as $area => $crops) {
            foreach ($crops as $one) {
                foreach ($one['over'] as $batch) {
                    $over[$one['crop']][] = [...$batch, 'area' => $area];
                }
            }
        }
        foreach ($areas as $area => $crops) {
            foreach ($crops as $one) {
                foreach ($one['gaps'] as $need) {
                    $left = $need['plants'];
                    $end = Carbon::parse($need['week'])->addDays(6)->toDateString();
                    foreach ($over[$one['crop']] ?? [] as $n => $batch) {
                        if ($left > 0 && $batch['plants'] > 0 && $batch['area'] !== $area && $batch['from'] <= $end && $batch['to'] >= $need['week']) {
                            $take = min($left, $batch['plants']);
                            $over[$one['crop']][$n]['plants'] -= $take;
                            $left -= $take;
                            $key = "{$one['crop']}{$batch['area']}{$area}{$need['week']}";
                            $helps[$key] = ['crop' => $one['crop'], 'from' => $batch['area'], 'to' => $area, 'week' => $need['week'], 'plants' => ($helps[$key]['plants'] ?? 0) + $take];
                        }
                    }
                }
            }
        }
        usort($helps, fn (array $one, array $other): int => $other['plants'] <=> $one['plants']);

        return $helps;
    }

    public static function monday(?Carbon $day = null): Carbon
    {
        return ($day ?? today())->copy()->startOfWeek(Carbon::MONDAY);
    }
}
