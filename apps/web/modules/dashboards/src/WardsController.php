<?php

namespace Modules\Dashboards;

use App\Models\User;
use App\Platform\Field\WardParts;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Visits\Rounds;

/** The day of a ward manager on one page, and the wards of a region next to each other. */
class WardsController
{
    private const MANY = 60;

    public function __construct(private readonly Access $access, private readonly WardParts $parts, private readonly ModuleManager $modules) {}

    /** Who needs help first. */
    public function index(Request $request): Response|RedirectResponse
    {
        $paths = $this->access->where($request->user(), 'reports.see');
        $in = Str::isUuid($request->query('in')) ? Area::find($request->query('in')) : null;
        if ($in !== null && $this->access->may($request->user(), 'reports.see', $in)) {
            $paths = [$in->path];
        }
        $few = Area::query()->where('level', 'ward')->whereNull('closed_at')->where(fn ($query) => Area::below($query, $paths, 'areas.path'))->limit(2)->get();
        if ($few->count() === 1) {
            return redirect("/hq/wards/{$few[0]->id}");
        }
        $all = fn (): Builder => DB::table('ward_state')->join('areas', 'areas.id', '=', 'ward_state.area_id')->whereNull('areas.closed_at')->where(function (Builder $query) use ($paths): void {
            $query->whereRaw('false');
            foreach ($paths as $path) {
                $query->orWhere('area_path', 'like', $path.'%');
            }
        });
        if (! $all()->exists()) {
            CountWard::dispatch();
        }
        $search = trim((string) $request->query('search'));
        $sort = array_key_exists((string) $request->query('by'), Measures::ALL) ? (string) $request->query('by') : null;
        $states = $all()->groupBy('state')->selectRaw('state, count(*) AS n')->pluck('n', 'state');
        [, $part, $whole] = Measures::ALL[$sort ?? 'visits'];
        $rows = $all()->when($search !== '', fn (Builder $query) => $query->where('areas.name', 'ilike', '%'.addcslashes($search, '%_\\').'%'))
            // The names of the numbers come from our own list and never from the address.
            ->when($sort !== null, fn (Builder $query) => $query->orderByRaw("(numbers->>'{$part}')::float / nullif((numbers->>'{$whole}')::float, 0) NULLS LAST"))
            ->orderByRaw("array_position(ARRAY['bad','watch','good','none'], state::text)")->orderBy('score')->orderBy('areas.name')
            ->limit(self::MANY)->get(['areas.id', 'areas.name', 'state', 'score', 'numbers']);
        $ids = $rows->pluck('id');
        $before = DB::table('ward_weeks')->whereIn('area_id', $ids)->where('week', today()->startOfWeek(Carbon::MONDAY)->subWeeks(4)->toDateString())->pluck('score', 'area_id');
        $managers = Assignment::query()->now()->whereIn('area_id', $ids)->where('role', 'ward-manager')->with('user')->orderBy('created_at')->get()->keyBy('area_id');

        return Inertia::render('wards/Index', [
            'in' => $in === null ? null : $this->small($in), 'wards' => $rows->map(function (object $one) use ($before, $managers): array {
                $numbers = json_decode($one->numbers, true);
                $manager = $managers[$one->id]->user ?? null;

                return [
                    'id' => $one->id, 'name' => $one->name, 'state' => $one->state, 'score' => (float) $one->score, 'change' => isset($before[$one->id]) ? round((float) $one->score - (float) $before[$one->id], 1) : null,
                    'farmers' => $numbers['farmers'] ?? 0, 'officers' => $numbers['officers'] ?? 0, 'alarms' => $numbers['alarms'] ?? 0, 'measures' => array_map(fn (array $measure) => [$measure['value'], $measure['state']], Measures::of($numbers)),
                    'why' => Measures::why($numbers), 'manager' => $manager === null ? null : ['name' => $manager->name, 'phone' => $manager->phone],
                ];
            }),
            'states' => $states, 'measures' => Measures::forPage(), 'by' => $sort, 'search' => $search, 'many' => $rows->count() === self::MANY,
            'counted' => $all()->max('counted_at') === null ? null : Carbon::parse($all()->max('counted_at'))->toIso8601String(),
            'jobs' => $this->modules->isOn('visits') && $this->access->may($request->user(), 'jobs.give'),
        ]);
    }

    public function show(Request $request, Area $area): Response
    {
        $me = $this->mine($request, $area);
        $numbers = CountWard::count($area, $this->parts);
        $names = $this->access->may($me, 'farmers.see', $area);
        $waiting = $names ? $this->parts->waitingFor($me, $area) : [];
        if (($numbers['officers'] ?? 0) === 0) {
            array_unshift($waiting, ['key' => 'officer', 'picture' => 'hands', 'tone' => 'bad', 'title' => 'Nobody visits farmers here', 'text' => 'Give somebody the role of field officer', 'href' => $this->access->may($me, 'people.manage', $area) ? '/hq/people/new' : null]);
        }
        $visits = $this->modules->isOn('visits') ? app(Rounds::class) : null;
        $toVisit = $visits !== null && $names ? $visits->toVisit($area) : [];
        $before = DB::table('ward_weeks')->where('area_id', $area->id)->where('week', today()->startOfWeek(Carbon::MONDAY)->subWeeks(4)->toDateString())->value('numbers');
        $old = $before === null ? [] : Measures::of(json_decode($before, true));
        [$state] = Measures::judge($numbers);

        return Inertia::render('wards/Show', [
            'ward' => $this->small($area), 'line' => $this->line($me, $area), 'state' => $state, 'many' => $this->many($me),
            'lead' => $this->lead($waiting, $toVisit, $area),
            'waiting' => array_slice($waiting, 0, 8), 'more' => max(0, count($waiting) - 8),
            'toVisit' => $toVisit, 'every' => Rounds::EVERY, 'numbers' => $numbers, 'measures' => Measures::forPage(),
            'values' => array_map(fn (array $one, string $key) => ['key' => $key, 'value' => $one['value'], 'state' => $one['state'], 'before' => $old[$key]['value'] ?? null], Measures::of($numbers), array_keys(Measures::ALL)),
            'team' => $visits?->team($area), 'why' => Measures::why($numbers),
            'can' => ['jobs' => $visits !== null && $this->access->may($me, 'jobs.give', $area), 'farmers' => $names, 'farms' => ! $names && $this->access->may($me, 'jobs.give', $area)],
        ]);
    }

    /** Farms where they are, only of who said yes to the place. Near ones stand together in one field of the map. */
    public function map(Request $request, Area $area): Response
    {
        $me = $this->mine($request, $area);
        abort_unless($this->access->may($me, 'farmers.see', $area), 404);
        $map = app(WardMap::class);

        return Inertia::render('wards/Map', [
            'ward' => $this->small($area), 'line' => $this->line($me, $area), 'many' => $this->many($me), ...$map->of($area),
            'cell' => $cell = preg_match('/^[0-5]-[0-5]$/', (string) $request->query('cell')) ? (string) $request->query('cell') : null,
            'farmers' => $cell === null ? [] : $map->farmers($area, $cell),
            'can' => ['jobs' => $this->modules->isOn('visits') && $this->access->may($me, 'jobs.give', $area)],
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $waiting
     * @param  list<array<string, mixed>>  $toVisit
     */
    private function lead(array $waiting, array $toVisit, Area $area): string
    {
        $n = count($waiting);

        return match (true) {
            $n === 1 => "{$waiting[0]['title']}.",
            $n > 1 => "{$n} things wait. First: ".lcfirst((string) $waiting[0]['title']).'.',
            $toVisit !== [] => "Nothing waits for a decision. Visit {$toVisit[0]['name']} next.",
            default => "All is well in {$area->name}.",
        };
    }

    private function mine(Request $request, Area $area): User
    {
        abort_unless($area->level === 'ward' && $this->access->may($request->user(), 'reports.see', $area), 404);

        return $request->user();
    }

    private function many(User $me): bool
    {
        return Area::query()->where('level', 'ward')->whereNull('closed_at')->where(fn ($query) => Area::below($query, $this->access->where($me, 'reports.see'), 'areas.path'))->limit(2)->count() > 1;
    }

    /** @return list<array{id: string, name: string}> The areas above that this person may open, the widest first */
    private function line(User $me, Area $area): array
    {
        return array_values($area->line()->filter(fn (Area $one) => $one->id !== $area->id && $this->access->may($me, 'reports.see', $one))->map(fn (Area $one) => $this->small($one))->all());
    }

    /** @return array{id: string, name: string} */
    private function small(Area $area): array
    {
        return ['id' => $area->id, 'name' => $area->name];
    }
}
