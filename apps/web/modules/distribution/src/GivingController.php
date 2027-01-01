<?php

namespace Modules\Distribution;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Nursery\Batch;
use Modules\Nursery\Nursery;

/** Sharing out, the cars, and where every plant went. */
class GivingController
{
    private const PICTURES = ['seed', 'feed', 'crate', 'medicine', 'can'];

    public function __construct(private readonly Giving $giving, private readonly Access $access, private readonly Things $things) {}

    public function index(Request $request): Response
    {
        [$all, $nursery] = $this->chosen($request);
        $things = $nursery === null ? [] : $this->open($nursery);
        $key = $request->query('thing');
        $thing = is_string($key) && isset($things[$key]) ? $key : array_key_first($things);

        return Inertia::render('distribution/Index', [
            'nurseries' => $this->names($all), 'nursery' => $nursery === null ? null : ['id' => $nursery->id, 'name' => $nursery->name],
            'things' => array_values($things), 'thing' => $thing, 'look' => $thing === null ? null : $this->giving->look($nursery, $thing),
            'goods' => $nursery === null ? [] : DB::table('goods')->leftJoin('goods_stock', fn ($join) => $join->on('goods_stock.goods_id', '=', 'goods.id')->where('nursery_id', $nursery->id))->whereNull('closed_at')->orderBy('name')->get(['id', 'name', 'unit', 'picture', DB::raw('coalesce("left", 0) AS "left"')]),
            'others' => $nursery === null ? [] : Nursery::query()->whereNull('closed_at')->whereKeyNot($nursery->id)->orderBy('name')->limit(300)->with('area')->get()->map(fn (Nursery $one): array => ['id' => $one->id, 'name' => "{$one->name}, {$one->area->name}"]),
            'pictures' => self::PICTURES,
        ]);
    }

    /**
     * Each thing with what is there, what waits and what is shared already.
     *
     * @return array<string, array<string, mixed>>
     */
    private function open(Nursery $nursery): array
    {
        $until = today()->addWeeks(Giving::WEEKS)->toDateString();
        $asked = DB::table('wishes')->where('area_path', 'like', $nursery->area_path.'%')->where('state', 'open')->where('week', '<=', $until)->groupBy('thing')->selectRaw('thing, sum(asked) AS n, count(*) AS farmers')->get()->keyBy('thing');
        $set = DB::table('allotments')->where('nursery_id', $nursery->id)->where('state', 'set')->whereNull('stop_id')->groupBy('thing')->selectRaw('thing, sum(amount) AS n')->pluck('n', 'thing');
        $ready = DB::table('batches')->where('nursery_id', $nursery->id)->where('state', 'ready')->where('old_on', '>=', today()->toDateString())->groupBy('crop_id')->selectRaw("'crop:' || crop_id AS thing, sum(alive) AS n")->pluck('n', 'thing');
        $goods = DB::table('goods_stock')->where('nursery_id', $nursery->id)->selectRaw("'goods:' || goods_id AS thing, \"left\" AS n")->pluck('n', 'thing');
        $promised = DB::table('allotments')->where('nursery_id', $nursery->id)->where('state', 'set')->groupBy('thing')->selectRaw('thing, sum(amount) AS n')->pluck('n', 'thing');
        $rows = [];
        foreach ($this->things->all() as $key => $thing) {
            $has = (int) ($ready[$key] ?? $goods[$key] ?? 0);
            if (! isset($asked[$key]) && $has === 0 && ! isset($set[$key])) {
                continue;
            }
            $rows[$key] = [...$thing, 'there' => max(0, $has - (int) ($promised[$key] ?? 0)), 'asked' => (int) ($asked[$key]->n ?? 0), 'farmers' => (int) ($asked[$key]->farmers ?? 0), 'set' => (int) ($set[$key] ?? 0)];
        }
        // First where something can be done now.
        uasort($rows, fn (array $one, array $other): int => [$other['there'] > 0 && $other['asked'] > 0, $other['asked']] <=> [$one['there'] > 0 && $one['asked'] > 0, $one['asked']]);

        return $rows;
    }

    public function share(Request $request, Nursery $nursery): RedirectResponse
    {
        $this->mustPlan($request, $nursery);
        $thing = $request->validate(['thing' => 'required|string|max:50'], Answers::SAY)['thing'];
        $done = $this->try(fn () => $this->giving->share($request->user(), $nursery, $thing));

        return back()->with('notice', "Shared with {$done['farmers']} ".($done['farmers'] === 1 ? 'farmer' : 'farmers').'. Now plan the car');
    }

    public function undo(Request $request, Nursery $nursery): RedirectResponse
    {
        $this->mustPlan($request, $nursery);
        $thing = $request->validate(['thing' => 'required|string|max:50'], Answers::SAY)['thing'];
        $this->try(fn () => $this->giving->undo($request->user(), $nursery, $thing));

        return back()->with('notice', 'Taken back. The wishes wait again');
    }

    public function send(Request $request, Nursery $nursery): RedirectResponse
    {
        $this->mustPlan($request, $nursery);
        $data = $request->validate(['to' => 'required|uuid', 'thing' => 'required|string|max:50', 'amount' => 'required|integer|between:1,10000000'], ['to.*' => 'Choose a nursery.', ...Answers::SAY]);
        $this->try(fn () => $this->giving->send($request->user(), $nursery, Nursery::whereNull('closed_at')->findOrFail($data['to']), $data['thing'], (int) $data['amount']));

        return back()->with('notice', 'They wait for a car');
    }

    public function addGoods(Request $request, Nursery $nursery, History $history): RedirectResponse
    {
        $this->mustPlan($request, $nursery);
        $data = $request->validate(['id' => 'nullable|uuid|exists:goods,id', 'name' => 'required_without:id|nullable|string|max:60', 'unit' => ['required_without:id', 'nullable', Rule::in(['bags', 'packets', 'pieces'])], 'picture' => ['required_without:id', 'nullable', Rule::in(self::PICTURES)], 'more' => 'required|integer|between:1,1000000'],
            ['name.*' => 'Write what it is.', 'unit.*' => 'Choose bags, packets or pieces.', 'picture.*' => 'Choose a picture.', 'more.*' => 'Write how many came.']);
        DB::transaction(function () use ($data, $nursery, $history): void {
            $id = $data['id'] ?? (string) Str::uuid7();
            if (! isset($data['id'])) {
                DB::table('goods')->insert(['id' => $id, 'name' => trim($data['name']), 'unit' => $data['unit'], 'picture' => $data['picture'], 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::statement('INSERT INTO goods_stock (nursery_id, goods_id, "left") VALUES (?, ?, ?) ON CONFLICT (nursery_id, goods_id) DO UPDATE SET "left" = goods_stock."left" + excluded."left"', [$nursery->id, $id, (int) $data['more']]);
            $history->record('goods.came', 'nursery', $nursery->id, $nursery->name, after: ['what' => DB::table('goods')->where('id', $id)->value('name'), 'how many' => (int) $data['more']]);
        });

        return back()->with('notice', 'In the store');
    }

    public function trips(Request $request): Response
    {
        [$all, $nursery] = $this->chosen($request);
        $waits = $nursery === null ? collect() : DB::table('allotments')->where('nursery_id', $nursery->id)->where('state', 'set')->whereNull('stop_id')->join('areas', 'areas.id', '=', 'allotments.area_id')->leftJoin('nurseries', 'nurseries.id', '=', 'to_nursery_id')
            ->groupBy('areas.id', 'areas.name', 'to_nursery_id', 'nurseries.name', 'thing')->selectRaw('areas.id AS area, areas.name, to_nursery_id, nurseries.name AS nursery, thing, sum(amount) AS amount, count(DISTINCT farmer_id) AS farmers')->orderByRaw('length(areas.name), areas.name')->get();
        $stops = [];
        foreach ($waits as $one) {
            $key = $one->to_nursery_id ?? $one->area;
            $stops[$key] ??= ['key' => $key, 'area' => $one->to_nursery_id === null ? $one->area : null, 'nursery' => $one->to_nursery_id, 'name' => $one->nursery ?? $one->name, 'farmers' => 0, 'load' => []];
            $stops[$key]['farmers'] = max($stops[$key]['farmers'], (int) $one->farmers);
            $stops[$key]['load'][] = [...$this->thing($one->thing), 'amount' => (int) $one->amount];
        }
        $last = DB::table('trip_stops')->whereIn('area_id', array_filter(array_column($stops, 'area')))->orderBy('id')->pluck('place', 'area_id');
        $trips = Trip::query()->with(['driver', 'stops.area', 'stops.toNursery'])->where('nursery_id', $nursery?->id)->orderByDesc('day')->orderByDesc('id')->cursorPaginate(20)->withQueryString();

        return Inertia::render('distribution/Trips', [
            'nurseries' => $this->names($all), 'nursery' => $nursery === null ? null : ['id' => $nursery->id, 'name' => $nursery->name], 'waits' => array_values($stops), 'places' => $last,
            'drivers' => $nursery === null ? [] : $this->drivers($nursery)->map(fn (User $one): array => ['id' => $one->id, 'name' => $one->name]),
            'trips' => array_map(fn (Trip $one): array => ['id' => $one->id, 'day' => $one->day->toDateString(), 'driver' => $one->driver->name, 'state' => $one->state, 'late' => $one->state !== 'done' && $one->day->lt(today()), 'stops' => $one->stops->map(fn (Stop $stop): array => ['name' => $stop->area->name ?? $stop->toNursery->name ?? '', 'done' => $stop->done_at !== null])], $trips->items()), 'next' => $trips->nextPageUrl(), 'today' => today()->toDateString(),
        ]);
    }

    public function planTrip(Request $request, Nursery $nursery): RedirectResponse
    {
        $this->mustPlan($request, $nursery);
        $data = $request->validate([
            'day' => 'required|date_format:Y-m-d|after:yesterday|before:+3 months', 'driver' => 'required|uuid', 'car' => 'nullable|string|max:40', 'tell' => 'boolean', 'stops' => 'required|array|between:1,20',
            'stops.*.area' => 'nullable|uuid|required_without:stops.*.nursery', 'stops.*.nursery' => 'nullable|uuid', 'stops.*.place' => 'required|string|max:80', 'stops.*.time' => 'nullable|date_format:H:i',
        ], ['day.*' => 'Choose a day from today.', 'driver.*' => 'Choose a driver.', 'stops.required' => 'Choose where the car goes.', 'stops.*.place.*' => 'Write where the farmers come.', 'stops.*.time.*' => 'Write a time, like 09:30.', 'stops.*' => 'Choose where the car goes.']);
        if (! $this->drivers($nursery)->contains('id', $data['driver'])) {
            throw ValidationException::withMessages(['driver' => 'Choose a driver.']);
        }
        $trip = $this->try(fn () => $this->giving->plan($request->user(), $nursery, $data));

        return redirect("/hq/giving/trips/{$trip->id}")->with('notice', 'The driver has it on his phone');
    }

    public function trip(Request $request, Trip $trip, PhoneGiving $phone): Response
    {
        $mine = $trip->driver_id === $request->user()->id;
        abort_unless($mine || $this->access->may($request->user(), 'nursery.plan', $trip->nursery->area), 404);
        $trip->load(['stops.area', 'stops.toNursery', 'stops.allotments' => fn ($query) => $query->orderBy('id')->limit(3000), 'stops.allotments.farmer', 'stops.allotments.batch']);
        $page = $phone->trip($trip);
        $states = $trip->stops->flatMap->allotments->keyBy('id');
        foreach ($page['stops'] as &$stop) {
            foreach ($stop['people'] as &$one) {
                unset($one['phone']);
                $it = $states[$one['id']];
                $one += ['state' => $it->state, 'broken' => $it->broken, 'proof' => $it->proof, 'by' => $it->proof_name, 'sign' => $it->sign];
            }
        }
        $told = app(ModuleManager::class)->isOn('messages') ? DB::table('messages')->whereIn('about', $trip->stops->map(fn (Stop $one): string => "stop:{$one->id}"))->selectRaw('sum(people) AS n, bool_or(example) AS example, max(state) FILTER (WHERE state = \'asks\') AS asks')->first() : null;

        return Inertia::render('distribution/Trip', [
            'trip' => [...$page, 'driver' => $trip->driver->name, 'nursery' => $trip->nursery_id], 'told' => $told?->n === null ? null : ['people' => (int) $told->n, 'example' => (bool) $told->example, 'asks' => $told->asks !== null],
            'can' => ['plan' => $this->access->may($request->user(), 'nursery.plan', $trip->nursery->area)], 'today' => today()->toDateString(),
        ]);
    }

    public function cancel(Request $request, Trip $trip): RedirectResponse
    {
        $this->mustPlan($request, $trip->nursery);
        $this->try(fn () => $this->giving->cancel($request->user(), $trip));

        return redirect("/hq/giving/trips?nursery={$trip->nursery_id}")->with('notice', 'The car stays here. Everything waits for the next one');
    }

    /** Somebody fetched it at the nursery, or the phone of the driver broke. */
    public function give(Request $request, Allotment $allotment): RedirectResponse
    {
        $this->mustPlan($request, Nursery::findOrFail($allotment->nursery_id));
        $data = $request->validate(['got' => Answers::rules('give')['got'], 'broken' => Answers::rules('give')['broken']], Answers::SAY);
        $this->try(fn () => $this->giving->give($request->user(), $allotment, ['got' => (int) $data['got'], 'broken' => (int) ($data['broken'] ?? 0), 'proof' => 'staff']));

        return back()->with('notice', 'Written down');
    }

    public function stop(Request $request, Stop $stop): RedirectResponse
    {
        $this->mustPlan($request, $stop->trip->nursery);
        $back = $this->try(fn () => $this->giving->leaveStop($request->user(), $stop));

        return back()->with('notice', $back === 0 ? 'Everybody came' : "{$back} did not come. Their plants are back");
    }

    /** From one batch to every field. */
    public function batch(Request $request, Batch $batch): Response
    {
        $me = $request->user();
        abort_unless(collect(['nursery.plan', 'nursery.release', 'reports.see'])->contains(fn (string $right): bool => $this->access->may($me, $right, $batch->nursery->area)), 404);
        $sum = DB::table('allotments')->where('batch_id', $batch->id)->whereNotNull('farmer_id')->selectRaw("count(DISTINCT farmer_id) FILTER (WHERE state = 'given') AS farmers, sum(got) AS got, sum(broken) AS broken, sum(got) FILTER (WHERE planted_on IS NOT NULL) AS planted, sum(died) AS died, sum(got) FILTER (WHERE died IS NOT NULL) AS known, sum(amount) FILTER (WHERE state = 'set') AS waits")->first();
        $why = DB::table('allotments')->where('batch_id', $batch->id)->where('died', '>', 0)->groupBy('died_why')->selectRaw('died_why AS why, sum(died) AS n')->orderByDesc('n')->get();
        $names = $this->access->where($me, 'farmers.see');
        $rows = Allotment::query()->where('batch_id', $batch->id)->whereNotNull('farmer_id')->where('state', 'given')->with('farmer.area')->orderByDesc('given_at')->orderBy('id')->cursorPaginate(50);
        $told = DB::table('messages')->where('about', "batch:{$batch->id}")->sum('people');

        return Inertia::render('distribution/Batch', [
            'batch' => ['id' => $batch->id, 'code' => $batch->code, 'name' => $batch->crop->name['en'], 'picture' => $batch->crop->picture, 'nursery' => $batch->nursery->name, 'stopped' => $batch->stopped_at?->toDateString()],
            'sum' => ['farmers' => (int) $sum?->farmers, 'got' => (int) $sum?->got, 'broken' => (int) $sum?->broken, 'planted' => (int) $sum?->planted, 'died' => (int) $sum?->died, 'known' => (int) $sum?->known, 'waits' => (int) $sum?->waits],
            'why' => $why, 'told' => (int) $told, 'made' => Batch::query()->where('parent_id', $batch->id)->with('nursery')->get()->map(fn (Batch $one): array => ['id' => $one->id, 'code' => $one->code, 'nursery' => $one->nursery->name]),
            'farms' => array_map(function (Allotment $one) use ($names): array {
                $see = collect($names)->contains(fn (string $path): bool => str_starts_with($one->area_path, $path));

                return ['id' => $one->id, 'farmer' => $see ? $one->farmer_id : null, 'name' => $see ? $one->farmer?->name : $one->farmer?->number, 'ward' => $one->farmer?->area->name, 'got' => $one->got, 'day' => $one->given_at?->toDateString(), 'planted' => $one->planted_on?->toDateString(), 'died' => $one->died];
            }, $rows->items()), 'next' => $rows->nextPageUrl(),
        ]);
    }

    /** What was asked, shared, given and planted, from the nation down to a ward. */
    public function numbers(Request $request): Response
    {
        $me = $request->user();
        $paths = array_values(array_unique([...$this->access->where($me, 'reports.see'), ...$this->access->where($me, 'nursery.plan')]));
        $area = $request->query('area') === null ? Area::query()->whereIn('path', $paths)->orderByRaw('length(path)')->first() : Area::findOrFail($request->query('area'));
        abort_if($area === null, 403);
        abort_unless(collect($paths)->contains(fn (string $path): bool => $area->isIn($path)), 404);
        $sums = 'sum(asked)::bigint AS asked, sum(waits)::bigint AS waits, sum(ready)::bigint AS ready, sum(given)::bigint AS given, sum(farmers)::bigint AS farmers, sum(planted)::bigint AS planted, sum(died)::bigint AS died';
        $things = DB::table('ward_giving')->where('area_path', 'like', $area->path.'%')->groupBy('thing')->selectRaw("thing, {$sums}")->orderByDesc('asked')->get();
        $thing = $things->contains('thing', $request->query('thing')) ? $request->query('thing') : $things->first()?->thing;
        $below = $thing === null ? [] : DB::select("SELECT c.id, c.name, {$sums} FROM areas c JOIN ward_giving g ON g.area_path ~>=~ c.path AND g.area_path ~<~ (rtrim(c.path, '/') || '0') WHERE c.parent_id = ? AND g.thing = ? GROUP BY c.id, c.name ORDER BY sum(waits) DESC, c.name LIMIT 500", [$area->id, $thing]);
        $line = $area->line()->filter(fn (Area $one): bool => collect($paths)->contains(fn (string $path): bool => $one->isIn($path)));

        return Inertia::render('distribution/Numbers', [
            'area' => ['id' => $area->id, 'name' => $area->name, 'level' => $area->level], 'line' => $line->values()->map(fn (Area $one): array => ['id' => $one->id, 'name' => $one->name]),
            'things' => $things->map(fn (object $one): array => [...$this->thing($one->thing), ...array_diff_key((array) $one, ['thing' => 1])]), 'thing' => $thing, 'below' => $below,
        ]);
    }

    /** @return array<string, mixed> */
    private function thing(string $key): array
    {
        return array_diff_key($this->things->get($key), ['months' => 1, 'step' => 1]);
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    private function drivers(Nursery $nursery): \Illuminate\Support\Collection
    {
        return Assignment::query()->now()->where('role', 'driver')->whereHas('area', fn ($query) => $query->whereRaw("? LIKE path || '%'", [$nursery->area_path])->orWhere('path', 'like', $nursery->area_path.'%'))->whereHas('user', fn ($query) => $query->whereNull('blocked_at'))->with('user')->limit(200)->get()
            ->map(fn (Assignment $one): User => $one->user)->unique('id')->sortBy('name')->values();
    }

    /** @return array{Collection<int, Nursery>, Nursery|null} */
    private function chosen(Request $request): array
    {
        $all = Nursery::query()->with('area')->whereNull('closed_at')->where(fn ($query) => Area::below($query, $this->access->where($request->user(), 'nursery.plan'), 'nurseries.area_path'))->orderBy('name')->limit(200)->get();

        return [$all, $all->firstWhere('id', $request->query('nursery')) ?? $all->first()];
    }

    /**
     * @param  Collection<int, Nursery>  $all
     * @return list<array{id: string, name: string}>
     */
    private function names(Collection $all): array
    {
        return array_values($all->map(fn (Nursery $one): array => ['id' => $one->id, 'name' => $one->name])->all());
    }

    private function mustPlan(Request $request, Nursery $nursery): void
    {
        abort_unless($this->access->may($request->user(), 'nursery.plan', $nursery->area), 404);
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $do
     * @return T
     */
    private function try(\Closure $do): mixed
    {
        try {
            return $do();
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['work' => $wrong->getMessage()]);
        }
    }
}
