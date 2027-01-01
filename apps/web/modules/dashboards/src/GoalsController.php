<?php

namespace Modules\Dashboards;

use App\Platform\Field\Produce;
use App\Platform\History\History;
use App\Platform\History\HistoryEntry;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** What the customer wants to reach. Who is measured never sets it: see Roles::NEVER_TOGETHER. */
class GoalsController
{
    private const LOW = 10;

    public function __construct(private readonly Access $access, private readonly History $history, private readonly Settings $settings, private readonly Produce $produce) {}

    public function index(Request $request): Response
    {
        $me = $request->user();
        $area = $this->area($request, $request->query('area')) ?? Area::where('path', $this->access->where($me, 'goals.manage')[0])->firstOrFail();

        return Inertia::render('wards/Goals', [
            'measures' => Measures::forPage(), 'low' => self::LOW,
            'area' => ['id' => $area->id, 'name' => $area->name, 'level' => $area->level],
            'line' => array_values($area->line()->filter(fn (Area $one) => $one->id !== $area->id && $this->access->may($me, 'goals.manage', $one))->map(fn (Area $one) => ['id' => $one->id, 'name' => $one->name])->all()),
            'below' => $area->level === 'region' ? [] : Area::query()->where('parent_id', $area->id)->whereNull('closed_at')->orderByRaw('length(name), name')->limit(200)->get(['id', 'name']),
            'plans' => Plan::query()->where('area_id', $area->id)->where('to_on', '>=', today()->subYear())->orderByDesc('to_on')->orderBy('name')->limit(100)->get()->map(fn (Plan $one) => [...$one->toPage(), 'over' => $one->to_on->isPast()]),
            'products' => array_map(fn (array $one) => ['key' => $one['key'], 'name' => $one['name']['en'], 'picture' => $one['picture'], 'unit' => $one['unit']], $this->produce->all()),
            'history' => HistoryEntry::query()->whereIn('subject_type', ['goals', 'plan'])->where('happened_at', '>', now()->subYear())->orderByDesc('happened_at')->limit(8)->get()
                ->map(fn (HistoryEntry $one) => ['id' => $one->id, 'at' => $one->happened_at->toIso8601String(), 'who' => $one->actor_name, 'action' => $one->action, 'subject' => $one->subject_name, 'reason' => $one->reason]),
            'nation' => $this->nation($request),
        ]);
    }

    /** The goals count for everybody, so they are set for the whole nation and never lower for one friend. */
    public function goals(Request $request): RedirectResponse
    {
        abort_unless($this->nation($request), 403);
        $rules = ['why' => 'required|string|max:300'];
        foreach (array_keys(Measures::ALL) as $key) {
            $rules["goals.{$key}"] = 'required|integer|between:'.self::LOW.',100';
        }
        $data = $request->validate($rules, ['why.*' => 'Write why, in a few words.', 'goals.*.*' => 'Choose a number from '.self::LOW.' to 100.']);
        $before = Measures::goals();
        $goals = array_map('intval', array_intersect_key($data['goals'], Measures::ALL));
        $moved = array_keys(array_diff_assoc($goals, $before));
        if ($moved === []) {
            throw ValidationException::withMessages(['why' => 'Nothing was changed.']);
        }
        DB::transaction(function () use ($goals, $before, $moved, $data): void {
            $this->settings->put('goals', $goals);
            $names = fn (array $all): array => array_combine(array_map(fn (string $key) => Measures::ALL[$key][0], $moved), array_map(fn (string $key) => $all[$key], $moved));
            $this->history->record('goals.changed', 'goals', 'goals', implode(', ', array_map(fn (string $key) => Measures::ALL[$key][0], $moved)), $names($before), $names($goals), $data['why']);
        });
        CountWard::dispatch();

        return back()->with('notice', 'The goals are changed. The wards are judged again.');
    }

    public function plan(Request $request, Area $area): RedirectResponse
    {
        abort_unless($area->level !== 'ward' && $this->access->may($request->user(), 'goals.manage', $area), 404);
        $data = $request->validate([
            'product' => ['required', Rule::in(array_column($this->produce->all(), 'key'))], 'from' => 'required|date_format:Y-m', 'to' => 'required|date_format:Y-m|after_or_equal:from', 'amount' => 'required|numeric|between:1,100000000000', 'share' => 'boolean',
        ], ['product.*' => 'Choose a product.', 'to.after_or_equal' => 'The last month stands before the first one.', 'from.*' => 'Choose the first month.', 'to.*' => 'Choose the last month.', 'amount.*' => 'Write how much you want.']);
        $product = $this->produce->find($data['product']) ?? abort(422);
        $from = Carbon::parse($data['from'].'-01');
        $to = Carbon::parse($data['to'].'-01')->endOfMonth()->startOfDay();
        if ($to->isPast() && ! $to->isToday()) {
            throw ValidationException::withMessages(['to' => 'These months are over.']);
        }
        if ($from->diffInMonths($to) > 24) {
            throw ValidationException::withMessages(['to' => 'A plan is for two years at most.']);
        }
        // Two plans for one product at one time would both be right, and nobody knows which.
        $other = Plan::query()->where('area_id', $area->id)->where('product', $data['product'])->where('from_on', '<=', $to)->where('to_on', '>=', $from)
            ->whereNot(fn ($query) => $query->where('from_on', $from->toDateString())->where('to_on', $to->toDateString()))->first();
        if ($other !== null) {
            throw ValidationException::withMessages(['from' => "There is a plan from {$other->from_on->format('F Y')} to {$other->to_on->format('F Y')} already. Erase it first."]);
        }
        $set = fn (string $id, float $amount) => Plan::updateOrCreate(['area_id' => $id, 'product' => $data['product'], 'from_on' => $from->toDateString(), 'to_on' => $to->toDateString()], [
            'name' => $product['name']['en'], 'picture' => $product['picture'], 'unit' => $product['unit'], 'amount' => $amount, 'set_by' => $request->user()->name,
        ]);
        DB::transaction(function () use ($area, $data, $set, $product, $from, $to): void {
            $before = Plan::query()->where('area_id', $area->id)->where('product', $data['product'])->where('from_on', $from->toDateString())->where('to_on', $to->toDateString())->value('amount');
            $set($area->id, round((float) $data['amount']));
            if ($data['share'] ?? false) {
                foreach ($this->shares($area, round((float) $data['amount'])) as $id => $amount) {
                    $set($id, $amount);
                }
            }
            $this->history->record('plan.set', 'plan', $area->id, "{$product['name']['en']}, {$area->name}", $before === null ? null : ['amount' => (float) $before], ['amount' => (float) $data['amount'], 'from' => $data['from'], 'to' => $data['to'], 'shared' => $data['share'] ?? false]);
        });

        return back()->with('notice', 'The plan is saved.');
    }

    public function erase(Request $request, Plan $plan): RedirectResponse
    {
        abort_unless($this->access->may($request->user(), 'goals.manage', $plan->area), 404);
        DB::transaction(function () use ($plan): void {
            $this->history->record('plan.erased', 'plan', $plan->area_id, "{$plan->name}, {$plan->area->name}", ['amount' => (float) $plan->amount, 'from' => $plan->from_on->format('Y-m'), 'to' => $plan->to_on->format('Y-m')]);
            $plan->delete();
        });

        return back()->with('notice', 'The plan is erased.');
    }

    /** @return array<string, float> Area below => its share, by how many farmers it has. Together exactly the whole. */
    private function shares(Area $area, float $amount): array
    {
        $farmers = [];
        foreach (Area::query()->where('parent_id', $area->id)->whereNull('closed_at')->where('level', '!=', 'ward')->get() as $one) {
            $farmers[$one->id] = (float) DB::table('ward_state')->where('area_path', 'like', $one->path.'%')->sum(DB::raw("(numbers->>'farmers')::float"));
        }
        $farmers = array_filter($farmers);
        $all = array_sum($farmers);
        arsort($farmers);
        $shares = array_map(fn (float $one): float => floor($amount * $one / $all), $farmers);
        $first = array_key_first($shares);
        if ($first !== null) {
            $shares[$first] += $amount - array_sum($shares);
        }

        return array_filter($shares);
    }

    private function nation(Request $request): bool
    {
        return $this->access->may($request->user(), 'goals.manage', Area::nation());
    }

    private function area(Request $request, mixed $id): ?Area
    {
        $area = str($id)->isUuid() ? Area::find($id) : null;
        abort_if($area !== null && ($area->level === 'ward' || ! $this->access->may($request->user(), 'goals.manage', $area)), 404);

        return $area;
    }
}
