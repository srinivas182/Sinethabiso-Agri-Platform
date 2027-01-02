<?php

namespace Modules\Approvals;

use App\Models\User;
use App\Platform\Field\ProofParts;
use App\Platform\History\Seals;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use App\Platform\People\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The room of the auditor, and the page of who answers. */
class AuditController
{
    public function __construct(private readonly Audits $audits, private readonly Access $access, private readonly ProofParts $proofs) {}

    public function index(Request $request, Seals $seals): Response
    {
        $write = $this->access->may($request->user(), 'audit.write');
        $all = Audit::query()->with('area')->orderByRaw("state = 'closed'")->orderByDesc('created_at')->limit(50)->get();
        $ids = $all->modelKeys();
        $items = DB::table('audit_items')->join('audit_samples', 'audit_samples.id', '=', 'audit_items.sample_id')->whereIn('audit_id', $ids)->groupBy('audit_id')->selectRaw('audit_id, count(*) AS n, count(ok) AS seen, count(*) FILTER (WHERE NOT ok) AS wrong')->get()->keyBy('audit_id');
        $points = DB::table('audit_points')->whereIn('audit_id', $ids)->where('what', 'finding')->groupBy('audit_id')->selectRaw("audit_id, count(*) AS n, count(*) FILTER (WHERE state <> 'done') AS open")->get()->keyBy('audit_id');

        return Inertia::render('approvals/Audits', [
            'audits' => $all->map(fn (Audit $one): array => [...$one->toPage(), 'items' => (int) ($items[$one->id]->n ?? 0), 'seen' => (int) ($items[$one->id]->seen ?? 0), 'wrong' => (int) ($items[$one->id]->wrong ?? 0), 'findings' => (int) ($points[$one->id]->n ?? 0), 'todo' => (int) ($points[$one->id]->open ?? 0)]),
            'open' => Point::query()->where('state', '!=', 'done')->orderByRaw("state = 'asked'")->orderBy('due_on')->limit(50)->get()->map(fn (Point $one): array => $one->toPage()),
            'odd' => DB::table('odd_things')->where('state', 'open')->count(), 'seals' => $seals->state(), 'can' => $write, 'nation' => ['id' => Area::nation()->id, 'name' => Area::nation()->name],
            'from' => today()->startOfMonth()->subMonth()->toDateString(), 'today' => today()->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(Answers::AUDIT, Answers::SAY);
        $audit = $this->audits->open($request->user(), Area::findOrFail($data['area']), $data);

        return redirect("/hq/audit/{$audit->id}");
    }

    public function show(Request $request, Audit $audit): Response
    {
        $samples = $audit->samples()->with('items')->orderBy('created_at')->get();
        $names = array_column($this->proofs->names(), null, 'kind');

        return Inertia::render('approvals/Audit', [
            'audit' => $audit->load('area')->toPage(), 'can' => $audit->state === 'open' && $this->access->may($request->user(), 'audit.write'),
            'samples' => $samples->map(fn (Sample $one): array => ['id' => $one->id, 'name' => $names[$one->kind]['name'] ?? $one->kind, 'picture' => $names[$one->kind]['picture'] ?? 'receipt', 'total' => $one->total, 'wanted' => $one->wanted, 'seed' => $one->seed, 'by' => $one->by_name, 'items' => $one->items->map(fn (Item $item): array => $item->toPage())]),
            'points' => $audit->points()->orderByDesc('weight')->orderBy('created_at')->get()->map(fn (Point $one): array => $one->toPage()), 'kinds' => array_values($names), 'today' => today()->toDateString(), 'due' => today()->addDays(7)->toDateString(),
        ]);
    }

    public function sample(Request $request, Audit $audit): RedirectResponse
    {
        $data = $request->validate(['kind' => 'required|string|max:20', 'many' => 'required|integer|between:1,100'], Answers::SAY);
        $this->try(fn () => $this->audits->sample($request->user(), $audit, $data['kind'], (int) $data['many']));

        return back()->with('notice', 'Chosen by chance. Nobody knew before');
    }

    /** The whole way of one thing. It is read fresh each time, so it shows what is true now. */
    public function trail(Request $request, string $kind, string $about): JsonResponse
    {
        return response()->json(['trail' => $this->proofs->find($kind)?->trail($about) ?? abort(404)]);
    }

    public function mark(Request $request, Item $item): RedirectResponse
    {
        $data = $request->validate(['ok' => 'required|boolean', 'note' => 'required_if:ok,false|nullable|string|max:500'], Answers::SAY);
        $this->try(fn () => $this->audits->mark($request->user(), $item->load('sample.audit'), (bool) $data['ok'], $data['note'] ?? null));

        return back()->with('notice', $data['ok'] ? 'This is right' : 'Written down');
    }

    public function close(Request $request, Audit $audit): RedirectResponse
    {
        $words = $request->validate(['words' => 'required|string|min:10|max:5000'], Answers::SAY)['words'];
        $this->try(fn () => $this->audits->close($request->user(), $audit, $words));

        return back()->with('notice', 'The report is ready');
    }

    public function ask(Request $request): RedirectResponse
    {
        $data = $request->validate(Answers::POINT, Answers::SAY);
        $this->try(function () use ($request, $data): void {
            $this->audits->point($request->user(), isset($data['audit']) ? Audit::findOrFail($data['audit']) : null, User::findOrFail($data['to']), [...$data, 'weight' => (int) $data['weight']]);
            if (isset($data['odd'])) {
                $this->audits->odd($request->user(), $data['odd'], 'asked', null);
            }
        });

        return back()->with('notice', 'Sent. You see the answer here');
    }

    /** Who can answer. By the name, or the people of one area. */
    public function people(Request $request, Roles $roles): JsonResponse
    {
        $name = trim((string) $request->query('name'));
        $rows = Assignment::query()->now()->whereNotIn('role', ['farmer', 'buyer'])->whereNotIn('role', Roles::ALONE)->where('user_id', '!=', $request->user()->id)->when(mb_strlen($name) < 2, fn ($query) => $query->whereRaw('false'))
            ->whereHas('user', fn ($query) => $query->whereNull('blocked_at')->where('name', 'ilike', addcslashes($name, '%_\\').'%'))->with(['user', 'area'])->limit(12)->get();

        return response()->json(['people' => $rows->unique('user_id')->values()->map(fn (Assignment $one): array => ['id' => $one->user_id, 'name' => $one->user->name, 'role' => $roles->find($one->role)->name ?? '', 'area' => $one->area->name])]);
    }

    public function point(Request $request, Point $point): Response
    {
        $me = $request->user();
        $write = $this->access->may($me, 'audit.write');
        abort_unless($write || $point->to_id === $me->id || $this->access->may($me, 'audit.see'), 404);

        return Inertia::render('approvals/Point', [
            'point' => $point->toPage(), 'words' => $point->words->map(fn (Said $one): array => $one->toPage()), 'trail' => $point->kind === null || $point->about === null ? null : $this->proofs->find($point->kind)?->trail($point->about),
            'can' => ['answer' => $point->to_id === $me->id && $point->state !== 'done', 'judge' => $write && $point->state !== 'done'], 'due' => today()->addDays(7)->toDateString(), 'today' => today()->toDateString(),
        ]);
    }

    public function answer(Request $request, Point $point): RedirectResponse
    {
        abort_unless($point->to_id === $request->user()->id, 404);
        $data = $request->validate(['words' => 'required|string|min:5|max:2000', 'file' => Audits::FILES], Answers::SAY);
        $this->try(fn () => $this->audits->answer($request->user(), $point, $data['words'], $request->file('file')));

        return back()->with('notice', 'Your answer is there');
    }

    public function judge(Request $request, Point $point): RedirectResponse
    {
        $data = $request->validate(['done' => 'required|boolean', 'words' => 'required_if:done,false|nullable|string|max:2000', 'due' => 'nullable|date_format:Y-m-d|after_or_equal:today'], Answers::SAY);
        $this->try(fn () => $this->audits->judge($request->user(), $point, (bool) $data['done'], $data['words'] ?? null, $data['due'] ?? null));

        return back()->with('notice', $data['done'] ? 'Finished' : 'Asked again');
    }

    public function file(Request $request, Point $point, Said $said): StreamedResponse
    {
        $me = $request->user();
        abort_unless($said->point_id === $point->id && ($point->to_id === $me->id || $this->access->may($me, 'audit.write') || $this->access->may($me, 'audit.see')), 404);

        // Always as a download: a file of somebody else never opens as a page of ours.
        return Storage::download($this->audits->file($said) ?? abort(404), $said->file_name, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function odd(Request $request): Response
    {
        $state = $request->query('show') === 'done' ? 'done' : 'open';
        $page = DB::table('odd_things')->join('areas', 'areas.id', '=', 'odd_things.area_id')->when($state === 'open', fn ($query) => $query->where('state', 'open'), fn ($query) => $query->where('state', '!=', 'open'))
            ->orderByDesc('odd_things.created_at')->orderByDesc('odd_things.id')->select(['odd_things.*', 'areas.name AS area'])->cursorPaginate(20, ['*'], 'cursor')->withQueryString();

        return Inertia::render('approvals/Odd', [
            'things' => array_map(fn (object $one): array => ['id' => $one->id, 'picture' => $one->picture, 'title' => $one->title, 'why' => $one->why, 'area' => $one->area, 'href' => $one->href, 'kind' => $one->kind, 'about' => $one->about, 'state' => $one->state, 'note' => $one->note, 'by' => $one->by_name], array_values($page->items())),
            'next' => $page->nextPageUrl(), 'before' => $page->previousPageUrl(), 'show' => $state, 'due' => today()->addDays(7)->toDateString(), 'today' => today()->toDateString(),
        ]);
    }

    public function fine(Request $request, string $odd): RedirectResponse
    {
        $note = $request->validate(['note' => 'required|string|min:3|max:300'], ['note.*' => 'Write the reason.'])['note'];
        $this->try(fn () => $this->audits->odd($request->user(), $odd, 'fine', $note));

        return back()->with('notice', 'Written down');
    }

    /**
     * @template T
     *
     * @param  callable(): T  $do
     * @return T
     */
    private function try(callable $do): mixed
    {
        try {
            return $do();
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['work' => $wrong->getMessage()]);
        }
    }
}
