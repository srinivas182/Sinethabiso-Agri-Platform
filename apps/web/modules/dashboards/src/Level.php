<?php

namespace Modules\Dashboards;

use App\Platform\Database\Copy;
use App\Platform\Field\Produce;
use App\Platform\Field\WardParts;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * A region, a province or the nation, added up from the kept counts of its wards.
 * Nothing here reads a farmer, so a nation is as quick as a region.
 */
class Level
{
    public const WEEKS = 12;

    private const MANAGERS = ['province' => 'provincial-manager', 'region' => 'regional-manager', 'ward' => 'ward-manager'];

    /** @var array<string, array<string, array<string, float>>> */
    private array $comes = [];

    public function __construct(private readonly WardParts $parts) {}

    /** @return array<string, mixed> */
    public function of(Area $area): array
    {
        $numbers = $this->add($area)[$area->id] ?? [];
        $children = $this->children($area);
        $plans = $this->plans($area);
        $ahead = $this->ahead($area);
        $before = $this->before($area);
        $now = Measures::of($numbers);
        $wards = Copy::db()->table('ward_state')->where('area_path', 'like', $area->path.'%')->groupBy('state')->selectRaw('state, count(*) AS n')->pluck('n', 'state');
        $points = $this->points($area, $numbers, $children, $plans);

        return [
            'numbers' => $numbers, 'state' => $this->judge($numbers), 'children' => $children, 'plans' => $plans, 'ahead' => $ahead, 'measures' => Measures::forPage(),
            'values' => array_map(fn (array $one, string $key) => ['key' => $key, 'value' => $one['value'], 'state' => $one['state'], 'before' => $before[$key]['value'] ?? null], $now, array_keys($now)),
            'why' => Measures::why($numbers), 'wards' => $wards, 'points' => $points,
            'lead' => $points[0]['title'] ?? ($numbers === [] ? 'The wards are counted for the first time. Come back in a few minutes.' : "All is well in {$area->name}."),
            'counted' => ($at = Copy::db()->table('ward_state')->where('area_path', 'like', $area->path.'%')->min('counted_at')) === null ? null : Carbon::parse($at)->toIso8601String(),
        ];
    }

    /** @return array<string, int|float> Only the kept counts, for one question */
    public function numbers(Area $area): array
    {
        return $this->add($area)[$area->id] ?? [];
    }

    /** @return list<array<string, mixed>> The areas right below that need help, the worst first */
    public function needHelp(Area $area): array
    {
        return array_values(array_filter($this->children($area), fn (array $one): bool => $one['state'] === 'bad'));
    }

    /**
     * The numbers of an area, or of each area right below it.
     *
     * @return array<string, array<string, int|float>>
     */
    private function add(Area $area, bool $below = false, int $depth = 0): array
    {
        $part = count(array_filter(explode('/', $area->path))) + ($below ? 2 : 1) + $depth;
        $all = [];
        foreach (Copy::db()->select(<<<'SQL'
            SELECT split_part(area_path, '/', ?) AS id, count(*) AS wards, count(*) FILTER (WHERE state = 'bad') AS bad_wards, count(*) FILTER (WHERE (numbers->>'alarms')::int > 0) AS alarm_wards,
                sum((numbers->>'farmers')::float) AS farmers, sum((numbers->>'officers')::float) AS officers, sum((numbers->>'asked')::float) AS asked, sum((numbers->>'new_week')::float) AS new_week,
                sum((numbers->>'visited')::float) AS visited, sum((numbers->>'asked_help')::float) AS asked_help, sum((numbers->>'helped')::float) AS helped, sum((numbers->>'trained')::float) AS trained, sum((numbers->>'trainings')::float) AS trainings,
                sum((numbers->>'kg_good')::float) AS kg_good, sum((numbers->>'kg_all')::float) AS kg_all, sum((numbers->>'kg_week')::float) AS kg_week, sum((numbers->>'jobs_due')::float) AS jobs_due, sum((numbers->>'jobs_in_time')::float) AS jobs_in_time,
                sum((numbers->>'harvest_week')::float) AS harvest_week, sum((numbers->>'eggs_week')::float) AS eggs_week
            FROM ward_state WHERE area_path LIKE ? GROUP BY 1
        SQL, [$part, $area->path.'%']) as $row) {
            // A number that no module gave stays away, so that it is never shown as zero.
            $all[$row->id] = array_map(fn ($one): int|float => $one + 0, array_diff_key(array_filter((array) $row, fn ($one): bool => $one !== null), ['id' => 1]));
        }

        return $all;
    }

    /** @param array<string, int|float> $numbers */
    public function judge(array $numbers): string
    {
        // One sick flock makes a ward red, and not a whole province.
        return Measures::judge([...$numbers, 'alarms' => 0])[0];
    }

    /** @return list<array<string, mixed>> Who needs help first */
    private function children(Area $area): array
    {
        $numbers = $this->add($area, below: true);
        $areas = Area::query()->where('parent_id', $area->id)->whereNull('closed_at')->orderByRaw('length(name), name')->limit(200)->get();
        $managers = Assignment::query()->now()->whereIn('area_id', $areas->modelKeys())->whereIn('role', self::MANAGERS)->with('user')->orderBy('created_at')->get()->keyBy('area_id');
        $order = ['bad' => 0, 'watch' => 1, 'good' => 2, 'none' => 3];
        $all = $areas->map(function (Area $one) use ($numbers, $managers): array {
            $own = $numbers[$one->id] ?? [];
            $manager = $managers[$one->id]->user ?? null;

            return [
                'id' => $one->id, 'name' => $one->name, 'level' => $one->level, 'state' => $one->level === 'ward' ? Measures::judge([...$own, 'alarms' => $own['alarm_wards'] ?? 0])[0] : $this->judge($own), 'score' => Measures::judge($own)[1],
                'farmers' => $own['farmers'] ?? 0, 'officers' => $own['officers'] ?? 0, 'wards' => $own['wards'] ?? 0, 'badWards' => $own['bad_wards'] ?? 0, 'alarms' => $own['alarm_wards'] ?? 0,
                'measures' => array_map(fn (array $measure) => [$measure['value'], $measure['state']], Measures::of($own)), 'why' => Measures::why($own), 'change' => null,
                'manager' => $manager === null ? null : ['name' => $manager->name, 'phone' => $manager->phone],
            ];
        })->all();
        usort($all, fn (array $one, array $other): int => [$order[$one['state']], $one['score']] <=> [$order[$other['state']], $other['score']]);

        return $all;
    }

    /** @return array<string, array{value: int|null, of: int|float, state: string}> Four weeks ago */
    private function before(Area $area): array
    {
        $row = Copy::db()->table('ward_weeks')->join('ward_state', 'ward_state.area_id', '=', 'ward_weeks.area_id')->where('area_path', 'like', $area->path.'%')->where('week', today()->startOfWeek(Carbon::MONDAY)->subWeeks(4)->toDateString());
        foreach (Measures::ALL as [, $part, $whole]) {
            $row->selectRaw("sum((ward_weeks.numbers->>'{$part}')::float) AS {$part}")->selectRaw("sum((ward_weeks.numbers->>'{$whole}')::float) AS {$whole}");
        }
        $numbers = array_filter((array) $row->first(), fn ($one): bool => $one !== null);

        return $numbers === [] ? [] : Measures::of(array_map(fn ($one): float => (float) $one, $numbers));
    }

    /**
     * The plans of an area that will not be reached, for the alerts.
     *
     * @return list<array<string, mixed>>
     */
    public function latePlans(Area $area): array
    {
        return array_values(array_filter($this->plans($area), fn (array $one): bool => $one['state'] === 'bad' && ! $one['blind']));
    }

    /**
     * The numbers of every area of one level. One query for the whole nation.
     *
     * @return array<string, array<string, int|float>>
     */
    public function everywhere(int $depth): array
    {
        return $this->add(Area::nation(), depth: $depth);
    }

    /**
     * What was brought, what still comes, and what was wanted. The worst first.
     *
     * @return list<array<string, mixed>>
     */
    private function plans(Area $area): array
    {
        $plans = Plan::query()->where('area_id', $area->id)->where('from_on', '<=', today())->where('to_on', '>=', today())->orderBy('name')->limit(40)->get();
        $came = [];
        $weeks = $plans->isEmpty() ? [] : $this->comes($area);
        $all = $plans->map(function (Plan $plan) use ($area, $weeks, &$came): array {
            [$from, $to] = [$plan->from_on, $plan->to_on];
            $came[$from->toDateString().$to->toDateString()] ??= $this->parts->cameTo($area->path, $from, $to);
            $in = (float) ($came[$from->toDateString().$to->toDateString()][$plan->product] ?? 0);
            $ahead = array_sum(array_filter($weeks[$plan->product] ?? [], fn (string $week): bool => $week <= $to->toDateString(), ARRAY_FILTER_USE_KEY));
            $part = (int) floor(($in + $ahead) / max(1.0, (float) $plan->amount) * 100);

            return [...$plan->toPage(), 'came' => round($in), 'comes' => round($ahead), 'part' => $part, 'state' => $part >= 95 ? 'good' : ($part >= 80 ? 'watch' : 'bad'),
                // Further than half a year nobody can see, and then the plan is not late yet.
                'blind' => $to->isAfter(today()->addWeeks(Plan::WEEKS_AHEAD)),
            ];
        })->all();
        usort($all, fn (array $one, array $other): int => $one['part'] <=> $other['part']);

        return $all;
    }

    /**
     * All that we expect. It is counted again each night, so ten minutes old is as good as new.
     *
     * @return array<string, array<string, float>>
     */
    private function comes(Area $area): array
    {
        return $this->comes[$area->id] ??= Cache::remember("comes:{$area->id}:".today()->toDateString(), 600, fn (): array => $this->parts->comesTo($area->path, today()->addWeeks(Plan::WEEKS_AHEAD)));
    }

    /** @return array{weeks: list<string>, products: list<array<string, mixed>>} The coming weeks, for each product apart */
    private function ahead(Area $area): array
    {
        $weeks = array_map(fn (int $n): string => today()->startOfWeek(Carbon::MONDAY)->addWeeks($n)->toDateString(), range(1, self::WEEKS));
        $known = collect(app(Produce::class)->all())->keyBy('key');
        $products = [];
        foreach ($this->comes($area) as $key => $byWeek) {
            $product = $known[$key] ?? null;
            $byWeek = array_intersect_key($byWeek, array_flip($weeks));
            if ($product !== null && array_sum($byWeek) >= 1) {
                $products[] = ['key' => $key, 'name' => $product['name']['en'], 'picture' => $product['picture'], 'unit' => $product['unit'], 'weeks' => array_map(fn (string $week): float => round($byWeek[$week] ?? 0), $weeks), 'sum' => round(array_sum($byWeek))];
            }
        }
        usort($products, fn (array $one, array $other): int => $other['sum'] <=> $one['sum']);

        return ['weeks' => $weeks, 'products' => array_slice($products, 0, 12)];
    }

    /**
     * What needs the person who leads this area. The most urgent first, each with a way to go there.
     *
     * @param  array<string, int|float>  $numbers
     * @param  list<array<string, mixed>>  $children
     * @param  list<array<string, mixed>>  $plans
     * @return list<array<string, mixed>>
     */
    private function points(Area $area, array $numbers, array $children, array $plans): array
    {
        $points = [];
        $alarms = (int) ($numbers['alarm_wards'] ?? 0);
        if ($alarms > 0) {
            $one = $alarms > 1 ? null : Copy::db()->table('ward_state')->join('areas', 'areas.id', '=', 'ward_state.area_id')->where('area_path', 'like', $area->path.'%')->whereRaw("(numbers->>'alarms')::int > 0")->first(['areas.id', 'areas.name']);
            $points[] = ['key' => 'alarms', 'picture' => 'gone', 'tone' => 'bad', 'title' => $one !== null ? "Many animals die in {$one->name}." : "Many animals die in {$alarms} wards.", 'text' => 'Ask if a vet is there', 'href' => $one !== null ? "/hq/wards/{$one->id}" : "/hq/wards?in={$area->id}"];
        }
        foreach ($plans as $plan) {
            if ($plan['state'] !== 'good' && ! $plan['blind']) {
                $points[] = ['key' => $plan['id'], 'picture' => $plan['picture'], 'tone' => $plan['state'] === 'bad' ? 'bad' : 'wait', 'title' => "{$plan['name']} will reach {$plan['part']}% of the plan.", 'text' => 'Plant more, or move food in time', 'href' => '#plan'];
            }
        }
        foreach ($children as $one) {
            if ($one['state'] === 'bad') {
                $why = $one['why'][0] ?? null;
                $points[] = ['key' => $one['id'], 'picture' => $why === null ? 'call' : Measures::ALL[$why][4], 'tone' => 'bad', 'title' => "{$one['name']} needs help.", 'text' => $why === null ? 'An alarm is open' : Measures::ALL[$why][0].": {$one['measures'][$why][0]}%", 'href' => $one['level'] === 'ward' ? "/hq/wards/{$one['id']}" : "/hq/today/{$one['id']}"];
            }
        }

        usort($points, fn (array $one, array $other): int => ($one['tone'] === 'bad' ? 0 : 1) <=> ($other['tone'] === 'bad' ? 0 : 1));

        return array_slice($points, 0, 6);
    }
}
