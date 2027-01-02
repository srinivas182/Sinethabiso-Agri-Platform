<?php

namespace Modules\Budgets;

use App\Platform\History\History;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Pictures;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Costs with a receipt, and who says yes. */
class CostsController
{
    use Tries;

    public function __construct(private readonly Costs $costs, private readonly Access $access, private readonly Budgets $budgets) {}

    /** @return Builder<Cost> The own ones, and those of the areas where this person decides */
    private function seen(Request $request): Builder
    {
        $me = $request->user();
        $all = $this->access->may($me, 'payments.see') || $this->access->may($me, 'accounts.manage');
        $paths = $this->access->where($me, 'costs.agree');

        return Cost::query()->when(! $all, fn ($query) => $query->where(fn ($query) => $query->where('by_id', $me->id)->orWhere(fn ($query) => Area::below($query, $paths, 'costs.area_path'))));
    }

    public function index(Request $request): Response
    {
        $me = $request->user();
        $mayAgree = $this->access->may($me, 'costs.agree') || $this->access->may($me, 'payments.approve');
        $show = $request->query('show') === 'all' || ! $mayAgree ? 'all' : 'asks';
        $page = $this->seen($request)->with('area')->when($request->query('kind'), fn ($query, $kind) => $query->where('kind', $kind))->orderByDesc('day')->orderByDesc('id')->cursorPaginate(30)->withQueryString();
        // The oldest first, and only so many as one person reads in one go.
        $asks = $show === 'asks' ? $this->seen($request)->with('area')->where('state', 'asks')->orderBy('created_at')->orderBy('id')->limit(30)->get() : new Collection;
        $left = $this->budgets->leftFor(array_values($asks->map(fn (Cost $one): array => [$one->area_path, $one->kind, $one->day->toDateString()])->all()));

        return Inertia::render('accounts/Costs', [
            'asks' => $asks->values()->map(fn (Cost $one, int $n): array => [...$one->toPage(), 'mine' => ! $this->costs->mayDecide($me, $one), 'left' => $left[$n] ?? null]), 'waits' => $mayAgree ? $this->seen($request)->where('state', 'asks')->count() : 0, 'costs' => collect($page->items())->map(fn (Cost $one): array => [...$one->toPage(), 'own' => $one->by_id === $me->id]), 'next' => $page->nextPageUrl(), 'before' => $page->previousPageUrl(),
            'show' => $show, 'areas' => $this->areas($request), 'today' => today()->toDateString(), 'limits' => ['alone' => $this->costs->alone(), 'big' => $this->costs->big()],
            'can' => ['write' => $this->access->may($me, 'costs.write'), 'agree' => $mayAgree, 'duties' => $this->access->may($me, 'accounts.manage'), 'limits' => $this->access->may($me, 'payments.approve')],
        ]);
    }

    /** @return list<array{id: string, name: string}> The own areas first, and then what is below them */
    private function areas(Request $request): array
    {
        $paths = $this->access->where($request->user(), 'costs.write');

        return $paths === [] ? [] : Area::query()->whereNull('closed_at')->where(fn ($query) => Area::below($query, $paths, 'areas.path'))->orderByRaw("array_position(ARRAY['nation','province','region','ward'], level::text), length(name), name")->limit(300)->get()->map(fn (Area $one): array => ['id' => $one->id, 'name' => $one->name])->all();
    }

    public function store(Request $request, Pictures $pictures): RedirectResponse
    {
        $data = $request->validate([...Answers::rules('cost'), 'photo' => 'nullable|file|max:12288', 'duties' => 'nullable|boolean'], Answers::SAY);
        $area = Area::findOrFail($data['area']);
        abort_unless($this->access->may($request->user(), 'costs.write', $area), 404);
        $pot = ($data['duties'] ?? false) && $this->access->may($request->user(), 'accounts.manage') ? 'duties' : 'costs';
        $photo = $request->hasFile('photo') ? $pictures->keep($request->file('photo'), 'costs', 1600) ?? throw ValidationException::withMessages(['photo' => 'This photo is broken. Take it again.']) : null;
        $cost = $this->try(fn () => $this->costs->write($request->user(), $area, [...$data, 'cents' => (int) $data['cents'], 'pot' => $pot], $photo));

        return back()->with('notice', $cost->state === 'agreed' ? 'Written down. Nobody else is needed' : 'Another person looks at it now');
    }

    /** What is left of the budget, while somebody still writes. */
    public function left(Request $request): JsonResponse
    {
        $data = $request->validate(['area' => 'required|uuid', 'kind' => 'required|string|max:10', 'day' => 'required|date_format:Y-m-d']);
        $area = Area::findOrFail($data['area']);
        abort_unless($this->access->may($request->user(), 'costs.write', $area), 404);

        return response()->json(['left' => $this->budgets->left($area->path, $data['kind'], Carbon::parse($data['day']))]);
    }

    public function decide(Request $request, Cost $cost): RedirectResponse
    {
        $data = $request->validate(Answers::rules('decide'), Answers::SAY);
        $done = $this->try(fn () => $this->costs->decide($request->user(), $cost, (bool) $data['yes'], $data['why'] ?? null));

        return back()->with('notice', ! $done ? 'Your yes is written down. One more person is needed' : ($data['yes'] ? 'Agreed' : 'The answer is no'));
    }

    public function destroy(Request $request, Cost $cost): RedirectResponse
    {
        abort_unless($cost->by_id === $request->user()->id || $this->access->may($request->user(), 'accounts.manage'), 404);
        $why = $request->validate(Answers::rules('why'), Answers::SAY)['why'];
        $this->try(fn () => $this->costs->takeBack($request->user(), $cost, $why));

        return back()->with('notice', 'Taken back');
    }

    public function photo(Request $request, Cost $cost): StreamedResponse
    {
        abort_unless($cost->photo_path !== null && $this->seen($request)->whereKey($cost->id)->exists(), 404);

        return Storage::response($cost->photo_path, null, ['Cache-Control' => 'private, max-age=600']);
    }

    /** Only who says yes to big costs changes what is big. */
    public function limits(Request $request, Settings $settings, History $history, ModuleManager $modules): RedirectResponse
    {
        // With that module two people change the rules.
        abort_if($modules->isOn('approvals'), 404);
        $data = $request->validate(Answers::rules('limits'), ['big.*' => 'This must be more than the small limit.', ...Answers::SAY]);
        DB::transaction(function () use ($data, $settings, $history): void {
            $before = ['alone' => $this->costs->alone() / 100, 'big' => $this->costs->big() / 100];
            $settings->put('costs.alone', (int) $data['alone']);
            $settings->put('costs.big', (int) $data['big']);
            $history->record('costs.limits', 'setting', 'costs', 'Costs', $before, ['alone' => $data['alone'] / 100, 'big' => $data['big'] / 100]);
        });

        return back()->with('notice', 'The limits are changed');
    }
}
