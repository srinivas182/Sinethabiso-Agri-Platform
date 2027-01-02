<?php

namespace Modules\Weighing;

use App\Platform\Field\Produce;
use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\Support\Code;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;

/** The scale of a ward: today's food, one slip, and a weight that somebody calls wrong. */
class OfficeController
{
    private const RANGES = [1, 7, 30];

    public function __construct(private readonly Scale $scale, private readonly Access $access, private readonly Produce $produce) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $paths = $this->paths($request);
        $wards = Area::query()->where('level', 'ward')->whereNull('closed_at')->where(fn ($query) => Area::below($query, $paths, 'areas.path'))->orderBy('name')->limit(4)->get();
        if ($wards->count() < 4) {
            // A ward or two is counted at once, so that what somebody weighed a second ago is there.
            $wards->each(fn (Area $ward) => CountWeights::count($ward, today()->toDateString()));
        }
        $range = in_array((int) $request->query('days'), self::RANGES, true) ? (int) $request->query('days') : 1;
        $from = today()->subDays($range - 1);
        $rows = fn (): Builder => DB::table('ward_weights')->whereBetween('day', [$from->toDateString(), today()->toDateString()])->where(fn (Builder $query) => $this->in($query, $paths, 'ward_weights.area_path'));
        $products = $rows()->groupBy('product', 'unit')->selectRaw('product, unit, max(name) AS name, max(picture) AS picture, sum(good) AS good, sum(refused) AS refused, sum(waiting) AS waiting, sum(slips) AS slips')->orderByDesc('slips')->orderBy('product')->limit(40)->get();
        // Kilos and eggs cannot be added up, so there is always one product on the screen.
        $product = $products->firstWhere('product', $request->query('product')) ?? $products->first();
        $of = fn (): Builder => $rows()->where('product', $product?->product);
        $byDay = $of()->groupBy('day')->selectRaw('day, sum(good + waiting) AS net')->pluck('net', 'day');
        $queue = DB::query()->fromSub(DB::table('weighings')->whereNull('grade')->whereNull('cancelled_at')->where('weighed_on', '>=', today()->subDays(Scale::LOT_DAYS)->toDateString())->where(fn (Builder $query) => $this->in($query, $paths, 'area_path'))->selectRaw('1')->limit(100), 'some')->count();

        return Inertia::render('weighing/Index', [
            'range' => $range, 'product' => $product?->product,
            'products' => $products->map(fn (object $one) => ['key' => $one->product, 'name' => $one->name, 'picture' => $one->picture, 'unit' => $one->unit, 'good' => (float) $one->good, 'refused' => (float) $one->refused, 'waiting' => (float) $one->waiting, 'slips' => (int) $one->slips]),
            'days' => $range === 1 ? [] : collect(range(0, $range - 1))->map(fn (int $n) => $from->copy()->addDays($n)->toDateString())->map(fn (string $day) => ['day' => $day, 'net' => (float) ($byDay[$day] ?? 0)]),
            'wards' => $of()->join('areas', 'areas.id', '=', 'ward_weights.area_id')->groupBy('areas.id', 'areas.name')->selectRaw('areas.name, sum(good + waiting) AS net')->orderByDesc('net')->limit(20)->get()->map(fn (object $one) => ['name' => $one->name, 'net' => (float) $one->net]),
            'places' => $of()->leftJoin('weigh_points', 'weigh_points.id', '=', 'ward_weights.point_id')->groupBy('weigh_points.id', 'weigh_points.name')->selectRaw('weigh_points.name, sum(good + waiting) AS net')->orderByDesc('net')->limit(20)->get()->map(fn (object $one) => ['name' => $one->name ?? 'At the farm', 'net' => (float) $one->net]),
            'queue' => $queue,
            'changes' => Change::query()->whereNull('decided_at')->where(fn ($query) => Area::below($query, $paths, 'weighing_changes.area_path'))->orderBy('created_at')->limit(20)->get()->map(fn (Change $one) => $one->toPage()),
            'points' => Point::query()->whereNull('closed_at')->where(fn ($query) => Area::below($query, $this->access->where($user, 'weights.correct'), 'weigh_points.area_path'))->with('area')->orderBy('name')->limit(100)->get()->map(fn (Point $one) => ['id' => $one->id, 'name' => $one->name, 'ward' => $one->area->name]),
            'wardsToSet' => Area::query()->where('level', 'ward')->whereNull('closed_at')->where(fn ($query) => Area::below($query, $this->access->where($user, 'weights.correct'), 'areas.path'))->orderByRaw('length(name), name')->limit(200)->get()->map(fn (Area $one) => ['id' => $one->id, 'name' => $one->name]),
            'can' => ['weigh' => $this->access->may($user, 'weights.write'), 'decide' => $this->access->may($user, 'weights.correct')],
        ]);
    }

    public function create(Request $request): Response
    {
        $wards = $this->access->where($request->user(), 'weights.write');

        return Inertia::render('weighing/New', [
            'products' => $this->produce->all(),
            'points' => Point::query()->whereNull('closed_at')->where(fn ($query) => Area::below($query, $wards, 'weigh_points.area_path'))->orderBy('name')->limit(200)->get()->map(fn (Point $one) => ['id' => $one->id, 'name' => $one->name, 'area' => $one->area_id]),
            'today' => today()->toDateString(),
        ]);
    }

    /** The people behind a name, a phone or the number on a card, with what each of them can sell. */
    public function farmers(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search'));
        if (mb_strlen($search) < 2) {
            return response()->json(['farmers' => []]);
        }
        $digits = (string) preg_replace('/\D/', '', $search);
        $found = Farmer::query()->here()->in($this->access->where($request->user(), 'weights.write'))->with('area')
            ->where(fn ($query) => $query->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%')->orWhere('number', strtoupper($search))->when(strlen($digits) >= 6, fn ($query) => $query->orWhere('phone', 'like', '%'.ltrim($digits, '0'))))
            ->orderBy('name')->orderBy('id')->limit(8)->get();
        $sells = $this->produce->of(array_values($found->modelKeys()), today());

        return response()->json(['farmers' => $found->map(fn (Farmer $one) => [
            'id' => $one->id, 'name' => $one->name, 'number' => $one->number, 'face' => $one->face, 'area' => $one->area->name, 'ward' => $one->area_id, 'sells' => (object) ($sells[$one->id] ?? []),
            'photo' => $one->photo_path === null ? null : "/hq/farmers/{$one->id}/photo?".substr(md5($one->photo_path), 0, 8),
        ])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([...Answers::rules('add'), 'farmer' => 'required|uuid'], ['farmer.*' => 'Choose a farmer.', ...Answers::SAY]);
        $farmer = Farmer::query()->here()->with('area')->findOrFail($data['farmer']);
        abort_unless($this->access->may($request->user(), 'weights.write', $farmer->area), 404);
        $slip = $this->try(fn () => $this->scale->weigh($request->user(), $farmer, $data, now()), 'crates');

        return redirect("/hq/weighing/slips/{$slip->number}?new=1");
    }

    public function slips(Request $request): Response|RedirectResponse
    {
        $search = trim((string) $request->query('search'));
        $slip = Weighing::numbered($search);
        if ($slip !== null && $this->maySee($request, $slip)) {
            return redirect("/hq/weighing/slips/{$slip->number}");
        }
        $paths = $this->paths($request);
        $state = $request->query('show');
        $slips = Weighing::query()->with('farmer')->where(fn ($query) => Area::below($query, $paths, 'weighings.area_path'))->where('weighed_on', '>=', today()->subDays(90)->toDateString())
            ->when($search !== '', fn ($query) => $query->whereIn('farmer_id', Farmer::query()->in($paths)->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%')->select('id')->limit(200)))
            ->when($state === 'waiting', fn ($query) => $query->whereNull('grade')->whereNull('cancelled_at'))->when($state === 'refused', fn ($query) => $query->where('grade', 'refused'))
            ->orderByDesc('weighed_on')->orderByDesc('number')->cursorPaginate(30)->withQueryString();

        return Inertia::render('weighing/Slips', [
            'slips' => array_map(fn (Weighing $one) => [...$one->toPage(), 'farmer' => $one->farmer->name], $slips->items()), 'next' => $slips->nextPageUrl(), 'search' => $search, 'show' => $state,
            'weigh' => $this->access->may($request->user(), 'weights.write'),
        ]);
    }

    public function show(Request $request, Weighing $slip): Response
    {
        abort_unless($this->maySee($request, $slip), 404);
        $user = $request->user();
        $link = url("/slip/{$slip->number}");

        return Inertia::render('weighing/Slip', [
            'slip' => [...$slip->toPage(), 'crates' => $slip->crates, 'tare' => (float) $slip->tare, 'graded' => $slip->graded_by, 'photo' => $slip->photo_path === null ? null : "/hq/weighing/slips/{$slip->number}/photo?".substr(md5($slip->photo_path), 0, 8)],
            'farmer' => ['id' => $slip->farmer->id, 'name' => $slip->farmer->name, 'number' => $slip->farmer->number, 'area' => $slip->area->name], 'point' => $slip->point?->name,
            'changes' => Change::where('number', $slip->number)->orderByDesc('created_at')->get()->map(fn (Change $one) => [...$one->toPage(), 'decide' => $this->mayDecide($request, $one, $slip)]),
            'code' => Code::of($link), 'link' => $link, 'fresh' => $request->boolean('new'),
            'can' => ['ask' => $slip->cancelled_at === null && $slip->lot === null && ($this->access->may($user, 'weights.write', $slip->area) || $this->access->may($user, 'weights.correct', $slip->area)), 'weigh' => $this->access->may($user, 'weights.write')],
        ]);
    }

    public function ask(Request $request, Weighing $slip): RedirectResponse
    {
        abort_unless($this->access->may($request->user(), 'weights.write', $slip->area) || $this->access->may($request->user(), 'weights.correct', $slip->area), 404);
        $data = $request->validate(Answers::rules('change'), Answers::SAY);
        $this->try(fn () => $this->scale->ask($request->user(), $slip, $data), 'why');

        return back()->with('notice', 'Sent. Another person decides');
    }

    public function decide(Request $request, Change $change): RedirectResponse
    {
        $slip = Weighing::numbered($change->number) ?? abort(404);
        abort_unless($this->access->may($request->user(), 'weights.correct', $slip->area), 404);
        $data = $request->validate(['yes' => 'required|boolean', 'answer' => 'nullable|required_if:yes,false|string|max:300'], ['answer.*' => 'Write why not, in a few words.']);
        $this->try(fn () => $this->scale->decide($request->user(), $change, (bool) $data['yes'], $data['answer'] ?? null), 'answer');

        return back()->with('notice', $data['yes'] ? 'Done. The old weight stays on the slip' : 'The slip stays as it is');
    }

    public function addPoint(Request $request, History $history): RedirectResponse
    {
        $data = $request->validate(['ward' => 'required|uuid', 'name' => 'required|string|max:80'], ['name.*' => 'Write the name of the place.', 'ward.*' => 'Choose a ward.']);
        $ward = Area::where('level', 'ward')->findOrFail($data['ward']);
        abort_unless($this->access->may($request->user(), 'weights.correct', $ward), 404);
        DB::transaction(function () use ($ward, $data, $history): void {
            $point = Point::create(['area_id' => $ward->id, 'area_path' => $ward->path, 'name' => trim($data['name'])]);
            $history->record('point.added', 'weigh-point', $point->id, $point->name, after: ['ward' => $ward->name]);
        });

        return back()->with('notice', 'The place is saved');
    }

    public function closePoint(Request $request, Point $point, History $history): RedirectResponse
    {
        abort_unless($this->access->may($request->user(), 'weights.correct', $point->area), 404);
        DB::transaction(function () use ($point, $history): void {
            $point->update(['closed_at' => now()]);
            $history->record('point.closed', 'weigh-point', $point->id, $point->name);
        });

        return back()->with('notice', 'The place is gone from the list');
    }

    private function mayDecide(Request $request, Change $change, Weighing $slip): bool
    {
        $me = $request->user();

        return $change->decided_at === null && $slip->by_id !== $me->id && $this->access->may($me, 'weights.correct', $slip->area) && ! $this->access->sameSide($me, $change->asked_by_id, 'weights.correct', $slip->area);
    }

    private function maySee(Request $request, Weighing $slip): bool
    {
        return array_any($this->paths($request), fn (string $path): bool => str_starts_with($slip->area_path, $path));
    }

    /** @return list<string> */
    private function paths(Request $request): array
    {
        $user = $request->user();

        return array_values(array_unique([...$this->access->where($user, 'farmers.see'), ...$this->access->where($user, 'weights.write'), ...$this->access->where($user, 'weights.correct')]));
    }

    /** @param list<string> $paths */
    private function in(Builder $query, array $paths, string $column): void
    {
        $query->whereRaw('false');
        foreach ($paths as $path) {
            $query->orWhere($column, 'like', $path.'%');
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $do
     * @return T
     */
    private function try(callable $do, string $field): mixed
    {
        try {
            return $do();
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages([$field => $wrong->getMessage()]);
        }
    }
}
