<?php

namespace Modules\Training;

use App\Models\User;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Rows;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;

class DaysController
{
    /** Up to here we count at once. Above it we use the numbers that were counted in the background. */
    private const FEW_WARDS = 3;

    public function __construct(private readonly Training $training, private readonly Access $access) {}

    public function index(Request $request): Response
    {
        $paths = $this->sees($request->user());
        $past = $request->query('show') === 'past';
        $days = TrainingDay::query()->in($paths)->with(['lesson', 'area'])->whereNull('cancelled_at')
            ->when($past, fn ($query) => $query->whereRaw('(on_day < ? OR done_at IS NOT NULL)', [today()])->orderByDesc('on_day'),
                fn ($query) => $query->where('on_day', '>=', today())->whereNull('done_at')->orderBy('on_day'))
            ->orderBy('id')->cursorPaginate(20)->withQueryString();

        return Inertia::render('training/Index', [
            'days' => array_map(fn (TrainingDay $one) => $one->toPage(), $days->items()), 'next' => $days->nextPageUrl(), 'past' => $past,
            'plans' => $this->access->may($request->user(), 'training.write'),
            // Each lesson asks the farmers once, so the page is there first.
            'need' => Inertia::defer(function () use ($paths) {
                $counted = $this->counted($paths);

                return $this->open()->map(fn (Lesson $lesson) => [
                    'id' => $lesson->id, 'name' => $lesson->name(), 'picture' => $lesson->picture, 'now' => in_array(now()->month, $lesson->months, true), 'farmers' => (int) ($counted[$lesson->id] ?? 0),
                ])->sortByDesc('farmers')->values();
            }),
        ]);
    }

    /** Who still needs a lesson. */
    public function need(Request $request, Lesson $lesson): Response
    {
        abort_if($lesson->published_at === null, 404);
        $paths = $this->sees($request->user());
        $ward = $request->query('ward') === null ? null : $this->wards($paths)->firstWhere('id', $request->query('ward'));
        $wards = $this->wards($paths);
        if ($ward === null && $wards->count() > self::FEW_WARDS) {
            // Nobody reads the names of a province. First the wards where most farmers wait.
            return Inertia::render('training/NeedWards', [
                'lesson' => ['id' => $lesson->id, 'name' => $lesson->name(), 'picture' => $lesson->picture],
                'farmers' => (int) ($this->counted($paths)[$lesson->id] ?? 0),
                'wards' => DB::table('ward_needs')->join('areas', 'areas.id', '=', 'ward_needs.area_id')->join('areas AS above', 'above.id', '=', 'areas.parent_id')
                    ->where('lesson_id', $lesson->id)->where('farmers', '>', 0)->where(fn ($query) => $this->under($query, $paths))
                    ->orderByDesc('farmers')->orderBy('areas.name')->limit(60)->get(['areas.id', 'areas.name', 'above.name AS region', 'farmers']),
            ]);
        }
        $farmers = $this->training->stillNeed(Farmer::query()->in($ward === null ? $paths : [$ward->path]), $lesson)
            ->with('area')->orderBy('name')->orderBy('id')->cursorPaginate(30)->withQueryString();

        return Inertia::render('training/Need', [
            'lesson' => ['id' => $lesson->id, 'name' => $lesson->name(), 'picture' => $lesson->picture],
            'farmers' => array_map(fn (Farmer $one) => $this->small($one), $farmers->items()), 'next' => $farmers->nextPageUrl(), 'previous' => $farmers->previousPageUrl(),
            'wards' => $wards->map(fn (Area $one) => ['id' => $one->id, 'name' => $one->name])->values(), 'ward' => $ward?->id,
            'plans' => $this->access->may($request->user(), 'training.write'),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('training/Plan', [
            'lessons' => $this->open()->map(fn (Lesson $one) => ['id' => $one->id, 'name' => $one->name(), 'picture' => $one->picture, 'minutes' => $one->minutes]),
            'wards' => $this->wards($this->access->where($request->user(), 'training.write'))->map(fn (Area $one) => ['id' => $one->id, 'name' => $one->name])->values(),
            'lesson' => $request->query('lesson'), 'ward' => $request->query('ward'), 'today' => today()->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lesson' => ['required', Rule::exists('lessons', 'id')->whereNotNull('published_at')], 'ward' => 'required|uuid', 'place' => 'required|string|max:120',
            'day' => 'required|date_format:Y-m-d|after_or_equal:today|before:+1 year', 'time' => 'nullable|date_format:H:i',
        ], ['lesson.*' => 'Choose a lesson.', 'ward.*' => 'Choose a ward.', 'place.*' => 'Write where it is.', 'day.*' => 'Choose a day from today.', 'time.*' => 'Write a time like 09:00.']);
        $ward = $this->wards($this->access->where($request->user(), 'training.write'))->firstWhere('id', $data['ward']);
        if ($ward === null) {
            throw ValidationException::withMessages(['ward' => 'Choose a ward.']);
        }
        $day = $this->training->plan($request->user(), Lesson::findOrFail($data['lesson']), $ward, ['place' => $data['place'], 'on_day' => $data['day'], 'at_time' => $data['time'] ?? null]);

        return redirect("/hq/training/days/{$day->id}")->with('notice', 'The training day is planned');
    }

    public function show(Request $request, TrainingDay $day): Response
    {
        $paths = $this->sees($request->user());
        abort_unless(array_filter($paths, fn (string $one) => $day->area->isIn($one)) !== [], 404);
        $search = trim((string) $request->query('search'));
        $farmers = Farmer::query()->here()->in([$day->area_path])->with('area')
            ->when($search !== '', fn (Builder $query) => $query->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('name')->orderBy('id')->cursorPaginate(60)->withQueryString();
        $came = DB::table('training_guests')->where('training_day_id', $day->id)->where('came', true)->whereIn('farmer_id', array_column($farmers->items(), 'id'))->pluck('farmer_id')->flip();

        return Inertia::render('training/Day', [
            'day' => $day->toPage(),
            'farmers' => array_map(fn (Farmer $one) => [...$this->small($one), 'came' => isset($came[$one->id])], $farmers->items()),
            'next' => $farmers->nextPageUrl(), 'previous' => $farmers->previousPageUrl(), 'search' => $search,
            'write' => $this->writes($request->user(), $day) && $day->cancelled_at === null, 'today' => ! $day->on_day->isFuture(),
        ]);
    }

    public function came(Request $request, TrainingDay $day): RedirectResponse
    {
        $this->mustWrite($request->user(), $day);
        $data = $request->validate(['farmer' => 'required|uuid', 'came' => 'required|boolean']);
        $farmer = Farmer::query()->here()->in([$day->area_path])->findOrFail($data['farmer']);
        if ($day->on_day->isFuture()) {
            throw ValidationException::withMessages(['came' => 'This day is still to come.']);
        }
        $this->training->came($request->user(), $day, $farmer, (bool) $data['came']);

        return back();
    }

    public function finish(Request $request, TrainingDay $day): RedirectResponse
    {
        $this->mustWrite($request->user(), $day);
        $this->training->finish($request->user(), $day, (bool) $request->validate(['done' => 'required|boolean'])['done']);

        return back()->with('notice', $request->boolean('done') ? 'Well done. The training is finished' : 'The list is open again');
    }

    public function cancel(Request $request, TrainingDay $day): RedirectResponse
    {
        $this->mustWrite($request->user(), $day);
        $reason = $request->validate(['reason' => 'required|string|max:200'], ['reason.*' => 'Write why.'])['reason'];
        if ($day->came > 0) {
            throw ValidationException::withMessages(['reason' => 'Farmers came already, so this day cannot be cancelled.']);
        }
        $this->training->cancel($request->user(), $day, $reason);

        return redirect('/hq/training')->with('notice', 'The training day is cancelled');
    }

    /** @return list<string> */
    private function sees(User $me): array
    {
        return array_values(array_unique([...$this->access->where($me, 'farmers.see'), ...$this->access->where($me, 'training.write')]));
    }

    private function writes(User $me, TrainingDay $day): bool
    {
        return $this->access->may($me, 'training.write', $day->area);
    }

    private function mustWrite(User $me, TrainingDay $day): void
    {
        abort_unless($this->writes($me, $day) && $day->cancelled_at === null, 404);
    }

    /** @return Collection<int, Lesson> */
    private function open(): Collection
    {
        return Lesson::query()->open()->orderBy('created_at')->orderBy('id')->limit(60)->get()->toBase();
    }

    /**
     * @param  list<string>  $paths
     * @return array<string, int> lesson => farmers who still need it
     */
    private function counted(array $paths): array
    {
        $wards = Area::query()->where('level', 'ward')->whereNull('closed_at')->where(fn ($query) => Area::below($query, $paths, 'areas.path'))->limit(self::FEW_WARDS + 1)->get();
        if ($wards->count() <= self::FEW_WARDS) {
            $needs = app(Needs::class);
            $wards->each(fn (Area $ward) => $needs->count($ward));
        } elseif (! DB::table('ward_needs')->exists()) {
            CountNeeds::dispatch();
        }

        return DB::table('ward_needs')->where(fn ($query) => $this->under($query, $paths))->groupBy('lesson_id')->selectRaw('lesson_id, sum(farmers) AS farmers')->pluck('farmers', 'lesson_id')->all();
    }

    /** @param list<string> $paths */
    private function under(Rows $query, array $paths): void
    {
        $query->whereRaw('false');
        foreach ($paths as $path) {
            $query->orWhere('ward_needs.area_path', 'like', $path.'%');
        }
    }

    /**
     * @param  list<string>  $paths
     * @return Collection<int, Area>
     */
    private function wards(array $paths): Collection
    {
        return Area::query()->where('level', 'ward')->whereNull('closed_at')->where(fn ($query) => Area::below($query, $paths, 'areas.path'))
            ->orderByRaw('length(name), name')->limit(500)->get()->toBase();
    }

    /** @return array<string, mixed> */
    private function small(Farmer $one): array
    {
        return [
            'id' => $one->id, 'number' => $one->number, 'name' => $one->name, 'area' => $one->area->name, 'farms' => $one->farms, 'face' => $one->face, 'asked' => true,
            'photo' => $one->photo_path === null ? null : "/hq/farmers/{$one->id}/photo?".substr(md5($one->photo_path), 0, 8),
        ];
    }
}
