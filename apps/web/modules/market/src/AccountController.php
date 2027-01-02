<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\Field\Produce;
use App\Platform\People\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Market\Pay\ExampleService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What belongs to a buyer besides the shop: people, doors, contracts, files and paying. */
class AccountController
{
    use Tries;

    public function __construct(private readonly Buyers $buyers, private readonly Joining $joining) {}

    private function me(Request $request): Buyer
    {
        return $this->buyers->of($request->user()) ?? abort(403);
    }

    /** Only who leads the shop changes who may order, and where the car goes. */
    private function boss(Request $request): Buyer
    {
        $buyer = $this->me($request);
        abort_unless(DB::table('buyer_people')->where('user_id', $request->user()->id)->where('boss', true)->exists(), 403);

        return $buyer;
    }

    public function show(Request $request): Response
    {
        $buyer = $this->me($request);
        $people = $buyer->people()->orderBy('name')->get();

        return Inertia::render('market/Account', [
            'buyer' => ['name' => $buyer->name, 'kind' => Buyer::KINDS[$buyer->kind][0] ?? 'Buyer', 'picture' => Buyer::KINDS[$buyer->kind][2] ?? 'shop', 'address' => $buyer->address, 'area' => $buyer->area->name, 'state' => $buyer->state, 'limit' => $buyer->limit_cents, 'days' => $buyer->days],
            'people' => $people->map(fn (User $one): array => ['id' => $one->id, 'name' => $one->name, 'phone' => $one->phone === null ? null : Phone::hidden($one->phone), 'boss' => (bool) $one->getRelation('pivot')->getAttribute('boss'), 'me' => $one->is($request->user())]),
            'places' => $buyer->places()->with('area')->get()->map(fn (Place $one): array => ['id' => $one->id, 'name' => $one->name, 'address' => $one->address, 'area' => $one->area->name]),
            'regions' => DB::table('areas AS r')->join('areas AS p', 'p.id', '=', 'r.parent_id')->where('r.level', 'region')->whereNull('r.closed_at')->orderBy('p.name')->orderByRaw('length(r.name), r.name')->limit(500)->get(['r.id', 'r.name', 'p.name AS province']),
            'boss' => $people->firstWhere('id', $request->user()->id)?->getRelation('pivot')->getAttribute('boss') === true, 'invite' => $request->session()->get('invite'),
        ]);
    }

    public function addPerson(Request $request): RedirectResponse
    {
        $buyer = $this->boss($request);
        $data = $request->validate(Answers::rules('person'), Answers::SAY);
        $phone = Phone::clean($data['phone']) ?? throw ValidationException::withMessages(['phone' => 'Write a phone number like 082 123 4567.']);
        $link = $this->try(fn () => $this->joining->addPerson($request->user(), $buyer, $data['name'], $phone));

        return back()->with('invite', $link)->with('notice', "{$data['name']} can order now");
    }

    public function dropPerson(Request $request, User $person): RedirectResponse
    {
        $buyer = $this->boss($request);
        $this->try(fn () => $this->joining->dropPerson($request->user(), $buyer, $person));

        return back()->with('notice', 'This person cannot order any more');
    }

    public function addPlace(Request $request): RedirectResponse
    {
        $buyer = $this->boss($request);
        $this->try(fn () => $this->joining->addPlace($request->user(), $buyer, $request->validate(Answers::rules('place'), Answers::SAY)));

        return back()->with('notice', 'The car finds this place now');
    }

    public function closePlace(Request $request, Place $place): RedirectResponse
    {
        abort_unless($place->buyer_id === $this->boss($request)->id, 404);
        $this->try(fn () => $this->joining->closePlace($request->user(), $place));

        return back()->with('notice', 'The car does not go there any more');
    }

    public function contracts(Request $request, Produce $produce, Contracts $contracts): Response
    {
        $buyer = $this->me($request);
        $names = array_column($produce->all(), null, 'key');
        $all = Contract::query()->where('buyer_id', $buyer->id)->with('place')->orderByDesc('created_at')->limit(60)->get();
        $brought = $contracts->brought($all->modelKeys());

        return Inertia::render('market/Contracts', [
            'contracts' => $all->map(fn (Contract $one): array => ['id' => $one->id, 'number' => $one->number, 'name' => $names[$one->product]['name']['en'] ?? 'Food', 'picture' => $names[$one->product]['picture'] ?? 'crate', 'unit' => $names[$one->product]['unit'] ?? 'kg', 'grade' => $one->grade, 'amount' => $one->amount, 'weekday' => $one->weekday, 'from' => $one->from_on->toDateString(), 'to' => $one->to_on->toDateString(), 'cents' => in_array($one->state, ['offered', 'agreed', 'ended'], true) ? $one->cents : null, 'state' => $one->state, 'why' => $one->state === 'ended' || $one->state === 'refused' ? $one->why : null, 'said' => $one->said, 'place' => $one->place?->name, 'whole' => $one->times() * $one->amount, 'brought' => $brought[$one->id] ?? 0]),
            'products' => array_values(array_map(fn (array $one): array => ['key' => $one['key'], 'name' => $one['name']['en'], 'picture' => $one['picture'], 'unit' => $one['unit']], $names)), 'places' => $buyer->places()->get(['id', 'name']), 'open' => $buyer->state === 'open', 'first' => today()->addDays(7)->toDateString(),
        ]);
    }

    public function want(Request $request, Contracts $contracts): RedirectResponse
    {
        $buyer = $this->me($request);
        $data = $request->validate(Answers::rules('contract'), Answers::SAY);
        $this->try(fn () => $contracts->want($request->user(), $buyer, [...$data, 'amount' => (int) $data['amount'], 'weekday' => (int) $data['weekday']]));

        return back()->with('notice', 'We write a price for you');
    }

    public function answer(Request $request, Contract $contract, Contracts $contracts): RedirectResponse
    {
        abort_unless($contract->buyer_id === $this->boss($request)->id, 404);
        $yes = (bool) $request->validate(['yes' => 'required|boolean'], Answers::SAY)['yes'];
        $this->try(fn () => $contracts->answer($request->user(), $contract, $yes));

        return back()->with('notice', $yes ? 'Agreed. It comes each week' : 'Good. Nothing comes');
    }

    /** What is there now, as a list for a spreadsheet. Write how much in the last column and give it back to the shop. */
    public function list(Request $request, Stock $stock, SalePrices $prices): StreamedResponse
    {
        $this->me($request);
        $now = $prices->today();
        $rows = $stock->there(Orders::first());

        return $this->file('tshala-list.csv', (function () use ($rows, $prices, $now): \Generator {
            yield ['Code', 'Food', 'Grade', 'Price in rand', 'There', 'Unit', 'How much I want'];
            foreach ($rows as $one) {
                $price = $prices->one($one->product, $one->grade, (int) $one->off, $now);
                if ($price !== null) {
                    yield ["{$one->product}|{$one->grade}|{$one->off}", Story::cell($one->called), $one->grade, number_format($price / 100, 2, '.', ''), (string) $one->amount, $one->unit, ''];
                }
            }
        })());
    }

    /** For who looks after food safety: every load in every order of some months. */
    public function safety(Request $request, Story $story): StreamedResponse
    {
        $buyer = $this->me($request);
        $from = $request->validate(['from' => 'nullable|date_format:Y-m-d'])['from'] ?? today()->subMonths(3)->toDateString();
        $orders = Order::query()->where('buyer_id', $buyer->id)->where('state', 'done')->where('day', '>=', Carbon::parse($from)->max(today()->subYears(2)))->with('lines.picks')->lazyById(100);

        return $this->file('tshala-food-safety.csv', $story->lines($orders));
    }

    public function pay(Request $request, Order $order, Paying $paying): RedirectResponse
    {
        abort_unless($order->buyer_id === $this->me($request)->id, 404);

        return redirect($this->try(fn () => $paying->start($request->user(), $order)));
    }

    /** The page of the example service. A real service has its own page on its own address. */
    public function example(Request $request, Payment $payment, Paying $paying): Response
    {
        abort_unless($paying->service() instanceof ExampleService && $payment->order->buyer_id === $this->me($request)->id, 404);

        return Inertia::render('market/PayExample', ['id' => $payment->id, 'cents' => $payment->cents, 'number' => $payment->order->number, 'order' => $payment->order_id, 'paid' => $payment->state === 'paid']);
    }

    public function examplePays(Request $request, Payment $payment, Paying $paying): RedirectResponse
    {
        abort_unless($paying->service() instanceof ExampleService && $payment->order->buyer_id === $this->me($request)->id && $payment->ref !== null, 404);
        ExampleService::pay($payment->ref);
        $paid = $paying->look($payment);

        return redirect("/shop/orders/{$payment->order_id}")->with('notice', $paid ? 'Paid. Thank you' : 'It is not paid yet');
    }

    /** @param \Generator<int, list<string>> $rows */
    private function file(string $name, \Generator $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out !== false) {
                fwrite($out, "\u{FEFF}");
                foreach ($rows as $row) {
                    fputcsv($out, $row, ',', '"', '');
                }
                fclose($out);
            }
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
