<?php

namespace Modules\Visits;

use App\Platform\People\Access;
use App\Platform\People\Area;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;

/** Who does what until when. Everybody sees the own jobs, and who gives jobs sees all of them there. */
class JobsController
{
    public function __construct(private readonly Rounds $rounds, private readonly Access $access) {}

    public function index(Request $request): Response
    {
        $me = $request->user();
        abort_unless($me->is_staff || $me->is_owner, 403);
        $gives = $this->access->where($me, 'jobs.give');
        $sees = array_values(array_unique([...$gives, ...$this->access->where($me, 'reports.see')]));
        $show = in_array($request->query('show'), ['late', 'done'], true) ? $request->query('show') : 'open';
        $mine = fn (Builder $query) => $query->where('for_id', $me->id)->orWhere(fn (Builder $inner) => Area::below($inner, $sees, 'tasks.area_path'));
        $tasks = Task::query()->with(['farmer', 'area'])->where($mine)->whereNull('cancelled_at')
            ->when($show === 'done', fn (Builder $query) => $query->whereNotNull('done_at')->where('due_on', '>', today()->subDays(90)->toDateString())->orderByDesc('due_on')->orderByDesc('id'), fn (Builder $query) => $query->whereNull('done_at')->orderBy('due_on')->orderBy('id'))
            ->when($show === 'late', fn (Builder $query) => $query->where('due_on', '<', today()->toDateString()))->cursorPaginate(30)->withQueryString();

        return Inertia::render('visits/Jobs', [
            'jobs' => array_map(fn (Task $one) => [...$one->toPage(), 'ward' => $one->area->name, 'mine' => $one->for_id === $me->id, 'finish' => $one->done_at === null && $this->rounds->mayFinish($me, $one), 'back' => $one->done_at === null && $this->access->may($me, 'jobs.give', $one->area)], $tasks->items()),
            'next' => $tasks->nextPageUrl(), 'show' => $show,
            'wards' => $gives === [] ? [] : Area::query()->where('level', 'ward')->whereNull('closed_at')->where(fn ($query) => Area::below($query, $gives, 'areas.path'))->orderByRaw('length(name), name')->limit(200)->get(['id', 'name']),
        ]);
    }

    /** What the form for a new job needs to know about one ward. */
    public function ward(Request $request, Area $area): JsonResponse
    {
        $this->give($request, $area);
        $search = trim((string) $request->query('search'));
        $names = $this->access->may($request->user(), 'farmers.see', $area);

        return response()->json([
            'team' => $this->rounds->team($area), 'farmers_too' => $names && $area->level === 'ward',
            'farmers' => mb_strlen($search) < 2 || ! $names || $area->level !== 'ward' ? [] : Farmer::query()->here()->where('area_path', 'like', $area->path.'%')->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%')->orderBy('name')->limit(6)->get()->map(fn (Farmer $one) => ['id' => $one->id, 'name' => $one->name, 'face' => $one->face]),
        ]);
    }

    public function store(Request $request, Area $area): RedirectResponse
    {
        $this->give($request, $area);
        $data = $request->validate(Rounds::taskRules(), Rounds::SAY);
        $task = $this->try(fn () => $this->rounds->give($request->user(), $area, $data), 'for');

        return back()->with('notice', "{$task->for_name} has a new job.");
    }

    public function done(Request $request, Task $task): RedirectResponse
    {
        abort_unless($this->rounds->mayFinish($request->user(), $task), 404);
        $data = $request->validate(['answer' => 'nullable|string|max:300'], Rounds::SAY);
        $this->try(fn () => $this->rounds->finish($request->user(), $task, $data['answer'] ?? null), 'answer');

        return back()->with('notice', 'Done. Thank you.');
    }

    public function back(Request $request, Task $task): RedirectResponse
    {
        abort_unless($this->access->may($request->user(), 'jobs.give', $task->area), 404);
        $this->try(fn () => $this->rounds->takeBack($request->user(), $task), 'answer');

        return back()->with('notice', 'The job is taken back.');
    }

    private function give(Request $request, Area $area): void
    {
        abort_unless($this->access->may($request->user(), 'jobs.give', $area), 404);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $do
     * @return T
     */
    private function try(Closure $do, string $field): mixed
    {
        try {
            return $do();
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages([$field => $wrong->getMessage()]);
        }
    }
}
