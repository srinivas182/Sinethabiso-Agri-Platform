<?php

namespace Modules\Market;

use App\Platform\Field\Produce;
use App\Platform\People\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Payments\Prices;

/** The contracts, for the office of the market. */
class ContractsController
{
    use Tries;

    public function __construct(private readonly Contracts $contracts, private readonly Produce $produce, private readonly Access $access) {}

    public function index(Request $request): Response
    {
        $show = $request->query('show') === 'old' ? 'old' : 'open';
        $page = Contract::query()->whereIn('state', $show === 'old' ? ['refused', 'ended'] : ['wanted', 'asks', 'offered', 'agreed'])->with(['buyer', 'place'])
            ->orderByRaw("array_position(ARRAY['wanted', 'asks', 'offered', 'agreed', 'refused', 'ended'], state::text)")->orderByDesc('created_at')->orderBy('id')->simplePaginate(40)->withQueryString();
        $brought = $this->contracts->brought(array_map(fn (Contract $one): string => $one->id, $page->items()));
        $names = array_column($this->produce->all(), null, 'key');

        return Inertia::render('market/ContractList', [
            'show' => $show, 'contracts' => array_map(fn (Contract $one): array => $this->row($one, $names, $brought[$one->id] ?? 0), $page->items()), 'next' => $page->nextPageUrl(), 'before' => $page->previousPageUrl(),
            'short' => $this->contracts->short(), 'buyers' => Buyer::query()->where('state', 'open')->orderBy('name')->limit(500)->get(['id', 'name']), 'first' => today()->addDays(7)->toDateString(),
            'products' => array_values(array_map(fn (array $one): array => ['key' => $one['key'], 'name' => $one['name']['en'], 'picture' => $one['picture'], 'unit' => $one['unit']], $names)), 'can' => $this->access->may($request->user(), 'market.write'),
        ]);
    }

    public function show(Request $request, Contract $contract, Prices $farmers, SalePrices $prices): Response
    {
        $contract->load(['buyer.area', 'place.area']);
        $names = array_column($this->produce->all(), null, 'key');
        $from = $this->contracts->broughtFrom($contract);
        $last = $contract->to_on->min(today()->addWeeks(Contracts::WEEKS));

        return Inertia::render('market/ContractPage', [
            'contract' => [...$this->row($contract, $names, $this->contracts->brought([$contract->id])[$contract->id] ?? 0), 'note' => $contract->note, 'by' => $contract->by_name, 'setBy' => $contract->set_by, 'agreedBy' => $contract->agreed_by, 'buyerBy' => $contract->buyer_by, 'why' => $contract->why, 'said' => $contract->said, 'times' => $contract->times()],
            // Only the weeks in which the car comes for this contract.
            'weeks' => array_values(array_filter($this->contracts->outlook($contract->product, $contract->from_on->max(today()), $last, $contract), fn (array $one): bool => Carbon::parse($one['week'])->addDays($contract->weekday - 1)->betweenIncluded($contract->from_on->max(today()), $contract->to_on))),
            'known' => today()->addWeeks(Contracts::WEEKS)->toDateString(), 'farm' => $farmers->today()[$contract->product][$contract->grade] ?? null, 'now' => $prices->one($contract->product, $contract->grade),
            'parts' => DB::table('contract_parts')->join('areas', 'areas.id', '=', 'contract_parts.area_id')->where('contract_id', $contract->id)->orderByDesc('amount')->get(['areas.name', 'contract_parts.amount', 'contract_parts.area_path'])->map(fn (object $one): array => ['name' => $one->name, 'amount' => (int) $one->amount, 'brought' => $from[$one->area_path] ?? 0]),
            'can' => $this->access->may($request->user(), 'market.write'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $buyer = Buyer::findOrFail($request->validate(['buyer' => 'required|uuid'], Answers::SAY)['buyer']);
        $data = $request->validate(Answers::rules('contract'), Answers::SAY);
        $one = $this->try(fn () => $this->contracts->want($request->user(), $buyer, [...$data, 'amount' => (int) $data['amount'], 'weekday' => (int) $data['weekday']]));

        return redirect("/hq/market/contracts/{$one->id}");
    }

    public function price(Request $request, Contract $contract): RedirectResponse
    {
        $cents = (int) $request->validate(['cents' => 'required|integer|between:1,10000000'], ['cents.*' => 'Write a price.'])['cents'];
        $this->try(fn () => $this->contracts->price($request->user(), $contract, $cents));

        return back()->with('notice', 'Another person agrees to it first');
    }

    public function end(Request $request, Contract $contract): RedirectResponse
    {
        $why = $request->validate(['why' => 'required|string|min:3|max:200'], Answers::SAY)['why'];
        $this->try(fn () => $this->contracts->end($request->user(), $contract, $why));

        return back()->with('notice', 'This contract ends now');
    }

    /**
     * @param  array<string, array<string, mixed>>  $names
     * @return array<string, mixed>
     */
    private function row(Contract $one, array $names, int $brought): array
    {
        return ['id' => $one->id, 'number' => $one->number, 'buyer' => $one->buyer->name, 'place' => $one->place->name ?? $one->buyer->address, 'name' => $names[$one->product]['name']['en'] ?? 'Food', 'picture' => $names[$one->product]['picture'] ?? 'crate', 'unit' => $names[$one->product]['unit'] ?? 'kg', 'grade' => $one->grade, 'amount' => $one->amount, 'weekday' => $one->weekday, 'from' => $one->from_on->toDateString(), 'to' => $one->to_on->toDateString(), 'cents' => $one->cents, 'state' => $one->state, 'whole' => $one->times() * $one->amount, 'brought' => $brought];
    }
}
