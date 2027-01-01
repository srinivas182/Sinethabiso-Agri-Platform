<?php

namespace Modules\Budgets;

use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** What each area may spend, and what it did with it. */
class BudgetsController
{
    use Tries;

    public function __construct(private readonly Budgets $budgets, private readonly Access $access) {}

    /** @return array{Area, list<array{id: string, name: string}>} */
    private function area(Request $request): array
    {
        $paths = array_values(array_unique([...$this->access->where($request->user(), 'reports.see'), ...$this->access->where($request->user(), 'payments.see'), ...$this->access->where($request->user(), 'accounts.manage')]));
        $area = $request->query('area') === null ? Area::query()->whereIn('path', $paths)->orderByRaw('length(path)')->first() : Area::findOrFail($request->query('area'));
        abort_if($area === null, 403);
        abort_unless(collect($paths)->contains(fn (string $path): bool => $area->isIn($path)), 404);

        return [$area, $area->line()->filter(fn (Area $one): bool => collect($paths)->contains(fn (string $path): bool => $one->isIn($path)))->values()->map(fn (Area $one): array => ['id' => $one->id, 'name' => $one->name])->all()];
    }

    public function index(Request $request): Response
    {
        $me = $request->user();
        [$area, $line] = $this->area($request);
        $seasons = Budgets::seasons();
        $season = collect($seasons)->firstWhere('key', $request->query('season')) ?? $seasons[0];
        $approve = $this->access->may($me, 'payments.approve');
        // How much of the season is over. A bar that is ahead of the time is a warning.
        $from = Carbon::parse($season['from']);
        $days = $from->diffInDays(Carbon::parse($season['to'])) + 1;

        return Inertia::render('accounts/Budgets', [
            'area' => ['id' => $area->id, 'name' => $area->name, 'level' => $area->level], 'line' => $line, 'seasons' => $seasons, 'season' => $season['key'], 'time' => (int) round(min(1, max(0, $from->diffInDays(today()) / $days)) * 100),
            'budgets' => $this->budgets->of($area, $season['from'], $season['to']), 'below' => $area->level === 'ward' ? [] : $this->budgets->below($area, $season['from'], $season['to']),
            'asks' => $approve || $this->access->may($me, 'accounts.manage') ? Budget::query()->where('state', 'asks')->with('area')->orderBy('created_at')->limit(50)->get()->map(fn (Budget $one): array => ['id' => $one->id, 'area' => $one->area->name, 'kind' => $one->kind, 'cents' => $one->cents, 'from' => $one->from_on->toDateString(), 'to' => $one->to_on->toDateString(), 'by' => $one->by_name, 'mine' => $one->by_id === $me->id || ! $approve]) : [],
            'can' => ['write' => $this->access->may($me, 'accounts.manage')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(Answers::rules('budget'), Answers::SAY);
        $this->try(fn () => $this->budgets->ask($request->user(), Area::findOrFail($data['area']), (string) $data['kind'], $data['season'], (int) $data['cents']));

        return back()->with('notice', 'Another person agrees to it now');
    }

    public function decide(Request $request, Budget $budget): RedirectResponse
    {
        $data = $request->validate(Answers::rules('decide'), Answers::SAY);
        $this->try(fn () => $this->budgets->decide($request->user(), $budget, (bool) $data['yes'], $data['why'] ?? null));

        return back()->with('notice', $data['yes'] ? 'The budget is agreed' : 'The answer is no');
    }

    /** One area, month by month: what farmers got, what the work cost, and on what. */
    public function report(Request $request): Response
    {
        [$area, $line] = $this->area($request);
        $from = today()->startOfMonth()->subMonths(5);
        $rows = DB::table('book_sums')->where('area_path', 'like', $area->path.'%')->where('month', '>=', $from->toDateString())->whereIn('account', ['farmers.food', 'costs.spent', 'income.sales'])->groupBy('month', 'account', 'kind')->selectRaw('month, account, kind, sum(cents)::bigint AS cents')->get();
        $months = [];
        for ($month = $from->copy(); $month->lte(today()); $month->addMonth()) {
            $of = $rows->where('month', $month->toDateString());
            $months[] = ['month' => $month->toDateString(), 'food' => (int) $of->where('account', 'farmers.food')->sum('cents'), 'costs' => (int) $of->where('account', 'costs.spent')->sum('cents'), 'income' => -(int) $of->where('account', 'income.sales')->sum('cents')];
        }

        return Inertia::render('accounts/Report', [
            'area' => ['id' => $area->id, 'name' => $area->name, 'level' => $area->level], 'line' => $line, 'months' => $months,
            'kinds' => $rows->where('account', 'costs.spent')->groupBy('kind')->map(fn ($some, $kind): array => ['kind' => $kind, 'cents' => (int) $some->sum('cents')])->where('cents', '!=', 0)->sortByDesc('cents')->values(),
            'below' => $area->level === 'ward' ? [] : DB::select("SELECT c.id, c.name, coalesce(sum(s.cents) FILTER (WHERE s.account = 'farmers.food'), 0)::bigint AS food, coalesce(sum(s.cents) FILTER (WHERE s.account = 'costs.spent'), 0)::bigint AS costs FROM areas c LEFT JOIN book_sums s ON s.area_path ~>=~ c.path AND s.area_path ~<~ (rtrim(c.path, '/') || '0') AND s.month >= ? WHERE c.parent_id = ? AND c.closed_at IS NULL GROUP BY c.id, c.name HAVING count(s.cents) > 0 ORDER BY 4 DESC, c.name LIMIT 500", [$from->toDateString(), $area->id]),
        ]);
    }
}
