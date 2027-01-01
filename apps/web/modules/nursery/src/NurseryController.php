<?php

namespace Modules\Nursery;

use App\Models\User;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\Support\Code;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Pictures;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The nursery of today: its jobs, its batches and the check before plants leave. */
class NurseryController
{
    public const RIGHTS = ['nursery.write', 'nursery.plan', 'nursery.release', 'reports.see'];

    public function __construct(private readonly Access $access, private readonly Growing $growing) {}

    public function index(Request $request): Response
    {
        $me = $request->user();
        [$all, $nursery] = $this->chosen($request);
        $batches = $nursery === null ? collect() : Batch::query()->open()->with('crop')->where('nursery_id', $nursery->id)->orderBy('sow_on')->orderBy('code')->limit(1000)->get()->map(fn (Batch $one): array => $one->toPage());
        $places = $nursery === null ? collect() : $nursery->places->map(fn (Place $one): array => $one->toPage());
        $regions = Area::query()->where('level', 'region')->whereNull('closed_at')->where(fn ($query) => Area::below($query, $this->access->where($me, 'nursery.plan'), 'areas.path'))->orderByRaw('length(name), name')->limit(200)->get();

        return Inertia::render('nursery/Index', [
            'nurseries' => $all->map(fn (Nursery $one): array => ['id' => $one->id, 'name' => $one->name]), 'nursery' => $nursery === null ? null : ['id' => $nursery->id, 'name' => $nursery->name, 'area' => $nursery->area->name],
            'jobs' => Jobs::of($batches, $places, today()), 'batches' => $batches->values(), 'places' => $places->values(), ...$this->lists($nursery, $me),
            'regions' => $regions->map(fn (Area $one): array => ['id' => $one->id, 'name' => $one->name]), 'kinds' => Place::KINDS, 'today' => today()->toDateString(), 'can' => $this->can($request, $nursery),
        ]);
    }

    public function batches(Request $request): Response
    {
        [$all, $nursery] = $this->chosen($request);
        $show = in_array($request->query('show'), ['planned', 'growing', 'ready', 'stopped', 'ended'], true) ? $request->query('show') : 'growing';
        $search = strtoupper(trim((string) $request->query('search')));
        $batches = Batch::query()->with(['crop', 'place'])->whereIn('nursery_id', $nursery === null ? [] : [$nursery->id])
            ->when($search !== '', fn (Builder $query) => $query->where('code', 'like', '%'.addcslashes($search, '%_\\').'%'), fn (Builder $query) => $query->where('state', $show))
            ->orderBy('ready_on', $show === 'ended' ? 'desc' : 'asc')->orderBy('id')->cursorPaginate(30)->withQueryString();

        return Inertia::render('nursery/Batches', [
            'nurseries' => $all->map(fn (Nursery $one): array => ['id' => $one->id, 'name' => $one->name]), 'nursery' => $nursery?->id, 'show' => $show, 'search' => $search,
            'batches' => array_map(fn (Batch $one): array => [...$one->toPage(), 'placeName' => $one->place?->name], $batches->items()), 'next' => $batches->nextPageUrl(), 'today' => today()->toDateString(),
        ]);
    }

    public function show(Request $request, Batch $batch): Response
    {
        $this->mustSee($request, $batch);
        $batch->load(['crop', 'place', 'lot', 'nursery.places']);
        $link = url("/plants/{$batch->code}");

        return Inertia::render('nursery/Batch', [
            'batch' => [...$batch->toPage(), 'placeName' => $batch->place?->name, 'nurseryName' => $batch->nursery->name, 'waits' => $batch->waitsForCheck(), 'endReason' => $batch->end_reason],
            'seed' => $batch->lot === null ? null : $batch->lot->toPage(),
            'diary' => DB::table('nursery_diary')->where('batch_id', $batch->id)->orderByDesc('on_day')->orderByDesc('created_at')->limit(100)->get()->map(fn (object $one): array => ['kind' => $one->kind, 'day' => $one->on_day, 'amount' => $one->amount, 'words' => $one->words, 'wait' => $one->wait_days, 'by' => $one->by_name]),
            'checks' => DB::table('batch_checks')->where('batch_id', $batch->id)->orderByDesc('created_at')->limit(20)->get()->map(fn (object $one): array => ['id' => $one->id, 'points' => json_decode($one->points, true), 'result' => $one->result, 'note' => $one->note, 'by' => $one->by_name, 'day' => substr($one->created_at, 0, 10), 'photo' => $one->photo_path === null ? null : "/hq/nursery/checks/{$one->id}/photo?".substr(md5($one->photo_path), 0, 8)]),
            'places' => $batch->nursery->places->map(fn (Place $one): array => $one->toPage()), ...$this->lists($batch->nursery, $request->user()),
            'jobs' => Jobs::of([$batch->toPage()], $batch->nursery->places->map(fn (Place $one): array => $one->toPage()), today()), 'code' => Code::of($link), 'today' => today()->toDateString(), 'can' => $this->can($request, $batch->nursery),
        ]);
    }

    /** One label for each tray, or as many as somebody wants. */
    public function label(Request $request, Batch $batch): Response
    {
        $this->mustSee($request, $batch);

        return Inertia::render('nursery/Label', [
            'batch' => ['code' => $batch->code, 'name' => $batch->crop->name['en'], 'picture' => $batch->crop->picture, 'variety' => $batch->variety, 'sown' => $batch->sown_on?->toDateString(), 'ready' => $batch->ready_on->toDateString(), 'trays' => $batch->trays, 'id' => $batch->id],
            'nursery' => $batch->nursery->name, 'code' => Code::of(url("/plants/{$batch->code}")),
        ]);
    }

    public function work(Request $request, string $about, Work $work): RedirectResponse
    {
        $data = $request->validate([...Answers::rules($about), 'of' => 'required|uuid', 'photo' => 'nullable|file|max:12288'], ['photo.*' => 'This photo cannot be used. Take it again.', ...Answers::SAY]);
        $id = (string) Str::uuid7();
        $this->try(fn () => $work->do($about, $request->user(), [...$data, 'id' => $id], $data['of']));
        if ($about === 'check' && $request->file('photo') instanceof UploadedFile) {
            $path = app(Pictures::class)->keep($request->file('photo'), 'plants', 1080);
            if ($path !== null) {
                $this->growing->keepPhoto($id, $path);
            }
        }

        return back()->with('notice', match ($about) {
            'sow' => 'Sown. Now put the label on the trays', 'water' => 'Water is written down', 'check' => ['yes' => 'These plants may leave now', 'later' => 'You see it again in 3 days', 'no' => 'Stopped. These plants cannot leave'][$data['result']], default => 'Written down',
        });
    }

    public function checks(Request $request): Response
    {
        $paths = $this->access->where($request->user(), 'nursery.release');
        // One batch that was looked at before, or what waits now.
        $one = Str::isUuid($request->query('batch')) ? $request->query('batch') : null;
        $batches = Batch::query()->with(['crop', 'place', 'nursery'])->where(fn ($query) => Area::below($query, $paths, 'batches.area_path'))
            ->when($one !== null, fn (Builder $query) => $query->whereKey($one)->whereIn('state', ['growing', 'ready', 'stopped']), fn (Builder $query) => $query->where('state', 'growing')->whereRaw('coalesce(look_on, ready_on - ?::int) <= ?', [Batch::LOOK_BEFORE, today()]))->orderByRaw('coalesce(look_on, ready_on), code')->limit(100)->get();

        return Inertia::render('nursery/Check', [
            'batches' => $batches->map(fn (Batch $one): array => [...$one->toPage(), 'placeName' => $one->place?->name, 'nurseryName' => $one->nursery->name]), 'today' => today()->toDateString(),
        ]);
    }

    public function photo(Request $request, string $check): StreamedResponse
    {
        $one = DB::table('batch_checks')->where('id', $check)->first() ?? abort(404);
        $this->mustSee($request, Batch::findOrFail($one->batch_id));
        abort_if($one->photo_path === null || ! Storage::exists($one->photo_path), 404);

        return Storage::response($one->photo_path, 'plants.jpg', ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=3600']);
    }

    public function end(Request $request, Batch $batch): RedirectResponse
    {
        abort_unless($this->access->may($request->user(), 'nursery.plan', $batch->nursery->area), 404);
        $this->try(fn () => $this->growing->end($request->user(), $batch));

        return back()->with('notice', 'Taken away');
    }

    public function addNursery(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:60', 'area' => 'required|uuid'], ['name.*' => 'Write the name of the nursery.', 'area.*' => 'Choose a region.']);
        $area = Area::where('level', 'region')->findOrFail($data['area']);
        abort_unless($this->access->may($request->user(), 'nursery.plan', $area), 404);
        $nursery = $this->growing->addNursery($request->user(), $area, trim($data['name']));

        return redirect("/hq/nursery?nursery={$nursery->id}")->with('notice', 'The nursery is here. Now add its places');
    }

    public function addPlace(Request $request, Nursery $nursery): RedirectResponse
    {
        abort_unless($this->access->may($request->user(), 'nursery.plan', $nursery->area), 404);
        $data = $request->validate(['name' => 'required|string|max:60', 'kind' => ['required', Rule::in(Place::KINDS)], 'trays' => 'nullable|integer|between:1,1000000'], ['name.*' => 'Write a name, like Tunnel 1.', 'kind.*' => 'Choose what it is.', 'trays.*' => 'Write how many trays fit.']);
        $this->growing->addPlace($request->user(), $nursery, [...$data, 'name' => trim($data['name'])]);

        return back()->with('notice', 'The place is saved');
    }

    public function closePlace(Request $request, Place $place): RedirectResponse
    {
        abort_unless($this->access->may($request->user(), 'nursery.plan', $place->nursery->area), 404);
        $this->try(fn () => $this->growing->closePlace($request->user(), $place));

        return back()->with('notice', 'The place is gone');
    }

    /** Anybody with a label in her hand may see what she got. Nobody sees a name. */
    public function check(string $code): Response
    {
        $code = strtoupper($code);
        $batch = Batch::with(['crop', 'nursery.area', 'lot'])->where('code', $code)->first();

        return Inertia::render('nursery/Plants', [
            'code' => $code, 'found' => $batch === null ? null : [
                'name' => $batch->crop->name['en'], 'picture' => $batch->crop->picture, 'variety' => $batch->variety, 'state' => $batch->state, 'sown' => $batch->sown_on?->toDateString(), 'checked' => $batch->released_at?->toDateString(),
                'plantBefore' => $batch->state === 'ready' ? $batch->old_on->toDateString() : null, 'old' => $batch->old_on->lt(today()), 'safe' => $batch->toPage()['safe'], 'region' => $batch->nursery->area->name,
            ],
        ]);
    }

    /** @return array{Collection<int, Nursery>, Nursery|null} */
    public function chosen(Request $request): array
    {
        $all = Nursery::query()->with(['area', 'places'])->whereNull('closed_at')->where(fn ($query) => Area::below($query, $this->paths($request), 'nurseries.area_path'))->orderBy('name')->limit(200)->get();

        return [$all, $all->firstWhere('id', $request->query('nursery')) ?? $all->first()];
    }

    /** @return list<string> */
    private function paths(Request $request): array
    {
        return array_values(array_unique(array_merge(...array_map(fn (string $right): array => $this->access->where($request->user(), $right), self::RIGHTS))));
    }

    /** @return array<string, mixed> Seed and sprays, only for who works with them */
    private function lists(?Nursery $nursery, User $me): array
    {
        $works = $nursery !== null && $this->access->may($me, 'nursery.write', $nursery->area);

        return [
            'lots' => ! $works ? [] : SeedLot::query()->with('crop')->where('nursery_id', $nursery->id)->whereNull('closed_at')->where('left', '>', 0)->orderBy('created_at')->limit(300)->get()->map(fn (SeedLot $one): array => $one->toPage()),
            'sprays' => ! $works ? [] : DB::table('sprays')->whereNull('closed_at')->orderBy('name')->limit(500)->get(['name', 'wait_days AS wait']),
        ];
    }

    /** @return array<string, bool> */
    private function can(Request $request, ?Nursery $nursery): array
    {
        $may = fn (string $right): bool => $nursery === null ? $this->access->may($request->user(), $right) : $this->access->may($request->user(), $right, $nursery->area);

        return ['work' => $may('nursery.write'), 'plan' => $may('nursery.plan'), 'release' => $may('nursery.release')];
    }

    private function mustSee(Request $request, Batch $batch): void
    {
        foreach ($this->paths($request) as $path) {
            if (str_starts_with($batch->area_path, $path)) {
                return;
            }
        }
        abort(404);
    }

    /** @param \Closure(): mixed $do */
    private function try(\Closure $do): void
    {
        try {
            $do();
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['work' => $wrong->getMessage()]);
        }
    }
}
