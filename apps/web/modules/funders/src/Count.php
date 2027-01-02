<?php

namespace Modules\Funders;

use App\Platform\Database\Copy;
use App\Platform\Field\Produce;
use App\Platform\Modules\ModuleManager;
use Illuminate\Support\Carbon;

/** Adds up a programme, and hides every group that is so small that somebody could guess who it is. */
class Count
{
    /** Fewer people than this are never shown as a number. */
    public const SMALL = 10;

    public function __construct(private readonly ModuleManager $modules, private readonly Produce $produce) {}

    public function programme(Programme $programme): void
    {
        $paths = $programme->areas()->pluck('path')->all();
        $until = $programme->to_on->lt(today()) ? $programme->to_on : today();
        $programme->update(['sums' => $paths === [] ? null : $this->sums($paths, $programme->from_on, $until), 'counted_at' => now()]);
    }

    /**
     * @param  list<string>  $paths
     * @return array<string, mixed>
     */
    private function sums(array $paths, Carbon $from, Carbon $until): array
    {
        [$in, $with] = $this->in($paths);
        $learned = $this->modules->isOn('training') ? 'EXISTS (SELECT 1 FROM farmer_lessons l WHERE l.farmer_id = f.id AND coalesce(l.came_at, l.passed_at) IS NOT NULL)' : 'false';
        $rows = Copy::db()->select("SELECT split_part(f.area_path, '/', 4) AS region, count(*) AS farmers, count(f.sex) AS sexes, count(*) FILTER (WHERE f.sex = 'woman') AS women, count(f.born) AS ages, count(*) FILTER (WHERE f.born > ?) AS young,
            count(*) FILTER (WHERE {$learned}) AS trained, sum(1 + greatest(coalesce(f.adults, 1) - 1, 0) + coalesce(f.children, 0)) AS people
            FROM farmers f WHERE {$in} AND f.left_at IS NULL AND f.merged_into IS NULL AND f.created_at < ? GROUP BY 1", [today()->year - 35, ...$with, $until->copy()->addDay()]);
        $all = ['farmers' => 0, 'sexes' => 0, 'women' => 0, 'ages' => 0, 'young' => 0, 'trained' => 0, 'people' => 0];
        $regions = [];
        foreach ($rows as $row) {
            foreach (array_keys($all) as $key) {
                $all[$key] += (int) $row->{$key};
            }
            $regions[$row->region] = (int) $row->farmers;
        }
        $names = Copy::db()->table('areas')->whereIn('id', array_filter(array_keys($regions)))->pluck('name', 'id');
        $shown = self::hide($regions);

        return [
            'farmers' => self::few($all['farmers']), 'people' => $all['farmers'] < self::SMALL ? null : $all['people'],
            'women' => self::part($all['women'], $all['sexes']), 'young' => self::part($all['young'], $all['ages']), 'trained' => $this->modules->isOn('training') ? self::part($all['trained'], $all['farmers']) : null,
            // Who was asked. A part of a few says nothing about all.
            'asked' => ['women' => $all['farmers'] === 0 ? 0 : (int) round($all['sexes'] / $all['farmers'] * 100), 'young' => $all['farmers'] === 0 ? 0 : (int) round($all['ages'] / $all['farmers'] * 100)],
            'regions' => collect($shown)->map(fn (?int $n, string $id): array => ['name' => $names[$id] ?? 'Other', 'farmers' => $n])->sortByDesc(fn (array $one): int => $one['farmers'] ?? 0)->values()->all(),
            'months' => $months = $all['farmers'] < self::SMALL ? [] : $this->months($paths, $from, $until),
            'kg' => $all['farmers'] < self::SMALL || ! $this->modules->isOn('weighing') ? null : round(array_sum(array_column($months, 'kg'))), 'paid' => $all['farmers'] < self::SMALL || ! $this->modules->isOn('payments') ? null : $this->paid($paths, $from, $until),
        ];
    }

    /** A whole number, or null when it is too small to show. */
    public static function few(int $n): ?int
    {
        return $n > 0 && $n < self::SMALL ? null : $n;
    }

    /** A part of a hundred. Hidden when the group, or the rest of it, is small. */
    public static function part(int $n, int $of): ?int
    {
        return $of < self::SMALL || ($n > 0 && $n < self::SMALL) || ($of - $n > 0 && $of - $n < self::SMALL) ? null : (int) round($n / $of * 100);
    }

    /**
     * One hidden number could be found with the total, so the next smallest is hidden with it.
     *
     * @param  array<string, int>  $groups
     * @return array<string, int|null>
     */
    public static function hide(array $groups): array
    {
        asort($groups);
        $shown = array_map(self::few(...), $groups);
        $hidden = array_keys(array_filter($shown, fn (?int $n): bool => $n === null));
        if (count($hidden) === 1 && count($shown) > 1) {
            foreach ($shown as $key => $n) {
                if ($n !== null && $n > 0) {
                    $shown[$key] = null;
                    break;
                }
            }
        }

        return $shown;
    }

    /**
     * @param  list<string>  $paths
     * @return list<array{month: string, kg: float}>
     */
    private function months(array $paths, Carbon $from, Carbon $until): array
    {
        if (! $this->modules->isOn('weighing')) {
            return [];
        }
        // Eggs are pieces, and pieces are no kilos.
        $kilos = array_values(array_map(fn (array $one): string => $one['key'], array_filter($this->produce->all(), fn (array $one): bool => $one['unit'] === 'kg')));
        [$in, $with] = $this->in($paths, 'w');
        $sums = collect(Copy::db()->select("SELECT to_char(month, 'YYYY-MM') AS month, sum(amount)::float AS kg FROM ward_month_weights w WHERE {$in} AND month >= ? AND month <= ? AND product = ANY(?) GROUP BY 1", [...$with, $from->copy()->startOfMonth()->toDateString(), $until->toDateString(), '{'.implode(',', array_map(fn (string $one): string => '"'.$one.'"', $kilos)).'}']))->pluck('kg', 'month');
        $months = [];
        for ($month = $from->copy()->startOfMonth(); $month->lte($until) && count($months) < 60; $month = $month->copy()->addMonth()) {
            $months[] = ['month' => $month->format('Y-m'), 'kg' => round((float) ($sums[$month->format('Y-m')] ?? 0))];
        }

        return $months;
    }

    /** @param list<string> $paths */
    private function paid(array $paths, Carbon $from, Carbon $until): int
    {
        [$in, $with] = $this->in($paths, 'p');

        return (int) round((int) Copy::db()->scalar("SELECT coalesce(sum(net), 0) FROM payments p WHERE {$in} AND state = 'paid' AND made_on >= ? AND made_on <= ?", [...$with, $from->toDateString(), $until->toDateString()]) / 100);
    }

    /**
     * @param  list<string>  $paths
     * @return array{string, list<string>}
     */
    private function in(array $paths, string $table = 'f'): array
    {
        return ['('.implode(' OR ', array_fill(0, count($paths), "{$table}.area_path LIKE ?")).')', array_map(fn (string $one): string => $one.'%', $paths)];
    }
}
