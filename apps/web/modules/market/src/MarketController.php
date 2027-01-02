<?php

namespace Modules\Market;

use App\Platform\Field\Produce;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use App\Platform\People\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Pictures;
use Modules\Payments\Prices;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The office of the market. */
class MarketController
{
    use Tries;

    public function __construct(private readonly Stock $stock, private readonly Orders $orders, private readonly SalePrices $prices, private readonly Access $access) {}

    /** What is there, the oldest first. */
    public function index(Request $request): Response
    {
        $page = Offer::query()->with('area')->where('state', 'open')->where('left', '>', 0)->orderBy('good_until')->orderBy('number')->cursorPaginate(24);
        $now = $this->prices->today();
        $kinds = DB::table('market_offers')->where('state', 'open')->where('left', '>', 0)->groupBy('product', 'grade', 'unit')->selectRaw("product, grade, unit, max(name->>'en') AS name, max(picture) AS picture, sum(\"left\") AS amount, count(*) AS loads")->get();

        return Inertia::render('market/Stock', [
            'offers' => array_map(fn (Offer $one): array => [...$one->toPage(), 'price' => $this->prices->one($one->product, $one->grade, $one->off, $now), 'cost' => $one->cost], $page->items()), 'next' => $page->nextPageUrl(), 'before' => $page->previousPageUrl(),
            'sum' => ['kg' => (int) $kinds->where('unit', 'kg')->sum('amount'), 'eggs' => (int) $kinds->where('unit', 'eggs')->sum('amount'), 'soon' => DB::table('market_offers')->where('state', 'open')->where('left', '>', 0)->where('good_until', '<=', today()->addDay()->toDateString())->count()],
            'noPrice' => $kinds->filter(fn (object $one): bool => ! isset($now[$one->product][$one->grade]))->pluck('name')->unique()->values(), 'today' => today()->toDateString(), 'most' => Stock::OFF, 'charities' => Buyer::query()->with('area')->where('state', 'open')->whereNotNull('charity_by')->orderBy('name')->limit(200)->get()->map(fn (Buyer $one): array => ['id' => $one->id, 'name' => $one->name, 'area' => $one->area->name]), 'can' => $this->access->may($request->user(), 'market.write'),
        ]);
    }

    public function cheaper(Request $request, Offer $offer): RedirectResponse
    {
        $off = (int) $request->validate(['off' => 'required|integer|between:0,'.Stock::OFF], Answers::SAY)['off'];
        $this->try(fn () => $this->stock->cheaper($request->user(), $offer, $off));

        return back()->with('notice', $off === 0 ? 'The normal price is back' : "Now {$off} of 100 less");
    }

    public function close(Request $request, Offer $offer): RedirectResponse
    {
        $data = $request->validate(['how' => 'required|in:given,thrown', 'why' => 'required|string|min:3|max:200'], Answers::SAY);
        $this->try(fn () => $this->stock->close($request->user(), $offer, $data['how'], $data['why']));

        return back()->with('notice', $data['how'] === 'given' ? 'Good. Somebody eats today' : 'Written down');
    }

    /** Nothing more of this food goes out. */
    public function stop(Request $request, Offer $offer): RedirectResponse
    {
        $why = $request->validate(['why' => 'required|string|min:3|max:200'], Answers::SAY)['why'];
        $this->try(fn () => $this->stock->stop($request->user(), $offer, $why));

        return redirect("/hq/market/loads/{$offer->number}")->with('notice', 'Stopped. Now call who has it');
    }

    /** One load: where it is, and who has it. */
    public function load(Offer $offer): Response
    {
        $rows = DB::table('market_picks')->join('market_orders', 'market_orders.id', '=', 'market_picks.order_id')->join('buyers', 'buyers.id', '=', 'market_orders.buyer_id')->where('offer', $offer->number)->where('market_orders.state', '!=', 'gone')
            ->orderBy('market_orders.day')->limit(300)->get(['market_orders.id', 'market_orders.number', 'market_orders.day', 'market_orders.state', 'buyers.name', 'buyers.phone', 'market_picks.amount', 'market_picks.got']);

        return Inertia::render('market/Load', ['offer' => $offer->load('area')->toPage(), 'who' => $rows->map(fn (object $one): array => ['id' => $one->id, 'number' => $one->number, 'day' => $one->day, 'state' => $one->state, 'name' => $one->name, 'phone' => $one->phone, 'amount' => (int) ($one->got ?? $one->amount)])]);
    }

    public function setPhoto(Request $request, Offer $offer, Pictures $pictures): RedirectResponse
    {
        abort_unless($this->access->may($request->user(), 'market.write') || $this->access->may($request->user(), 'weights.write', $offer->area) || $this->access->may($request->user(), 'weights.correct', $offer->area), 404);
        $request->validate(['photo' => 'required|file|max:12288'], Answers::SAY);
        $this->stock->keepPhoto($offer, $pictures->keep($request->file('photo'), 'offers', 1000) ?? throw ValidationException::withMessages(['photo' => 'This photo is broken. Take it again.']));

        return back()->with('notice', 'Buyers see this photo now');
    }

    public function orderList(Request $request): Response
    {
        $show = in_array($request->query('show'), ['plan', 'way', 'late', 'all'], true) ? (string) $request->query('show') : 'plan';
        $plan = Order::query()->where('state', 'booked')->whereNull('drive_id');
        $query = match ($show) {
            'plan' => (clone $plan)->orderBy('day')->orderBy('area_path')->orderBy('id'),
            'way' => Order::query()->where('state', 'driving')->orderBy('day')->orderBy('id'),
            // The few bills that are open first, and then their orders. Not the other way round.
            'late' => Order::query()->where('state', 'done')->where('pay_until', '<', today()->toDateString())->whereNull('paid_at')->whereRaw("income_id = ANY(ARRAY(SELECT id FROM incomes WHERE state = 'open'))")->orderBy('pay_until')->orderBy('id'),
            default => Order::query()->orderByDesc('day')->orderByDesc('id'),
        };
        $page = $query->with(['buyer.area', 'place.area', 'lines', 'income'])->cursorPaginate($show === 'plan' ? 60 : 30)->withQueryString();

        return Inertia::render('market/OrderList', [
            'show' => $show, 'orders' => array_map(fn (Order $one): array => [...$one->toPage(), 'buyer' => $one->buyer->name, 'kind' => $one->buyer->kind, ...$one->door()], $page->items()), 'next' => $page->nextPageUrl(), 'before' => $page->previousPageUrl(),
            'counts' => ['plan' => $plan->count(), 'way' => Order::query()->where('state', 'driving')->count()], 'drivers' => $show === 'plan' ? $this->drivers() : [],
            'drives' => Drive::query()->with('driver')->withCount('orders')->where('day', '>=', today()->subDay()->toDateString())->orderBy('day')->orderBy('id')->limit(60)->get()->map(fn (Drive $one): array => ['id' => $one->id, 'driver' => $one->driver->name, 'day' => $one->day->toDateString(), 'car' => $one->car, 'state' => $one->state, 'orders' => (int) $one->getAttribute('orders_count')]),
            'today' => today()->toDateString(),
        ]);
    }

    /** @return list<array{id: string, name: string, area: string}> */
    private function drivers(): array
    {
        return array_values(Assignment::query()->now()->where('role', 'driver')->whereHas('user', fn ($query) => $query->whereNull('blocked_at'))->with(['user', 'area'])->limit(300)->get()->map(fn (Assignment $one): array => ['id' => $one->user_id, 'name' => $one->user->name, 'area' => $one->area->name])->sortBy('name')->all());
    }

    public function order(Order $order): Response
    {
        $order->load(['lines.picks.from.area', 'income', 'drive.driver', 'buyer.area', 'place.area']);

        return Inertia::render('market/OrderPage', [
            'order' => $order->toPage(), 'buyer' => ['id' => $order->buyer_id, 'name' => $order->buyer->name, 'phone' => $order->buyer->phone, ...$order->door()], 'bill' => $order->income?->number, 'taken' => $order->taken_by, 'sign' => $order->sign, 'done' => $order->done_at?->toIso8601String(), 'by' => $order->by_name,
            'drive' => $order->drive === null ? null : ['id' => $order->drive->id, 'driver' => $order->drive->driver->name, 'day' => $order->drive->day->toDateString()],
            'from' => $order->lines->flatMap(fn (Line $line) => $line->picks->map(fn (Pick $one): array => ['number' => $one->offer, 'name' => $line->name, 'unit' => $line->unit, 'ward' => $one->from->area->name, 'farms' => $one->from->farms, 'amount' => $one->got ?? $one->amount, 'stopped' => $one->from->state === 'stopped']))->values(),
            'claims' => Claim::query()->where('order_id', $order->id)->orderBy('created_at')->get()->map(fn (Claim $one): array => $one->toPage()),
        ]);
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $why = $request->validate(['why' => 'required|string|min:3|max:200'], Answers::SAY)['why'];
        $this->try(fn () => $this->orders->cancel($request->user(), $order, $why));

        return back()->with('notice', 'The order is gone');
    }

    public function plan(Request $request, Drives $drives): RedirectResponse
    {
        $data = $request->validate(Answers::rules('plan'), Answers::SAY);
        if (! in_array($data['driver'], array_column($this->drivers(), 'id'), true)) {
            throw ValidationException::withMessages(['driver' => 'Choose a driver.']);
        }
        $drive = $this->try(fn () => $drives->plan($request->user(), ['driver' => $data['driver'], 'day' => $data['day'], 'car' => $data['car'] ?? null, 'orders' => array_values($data['orders'])]));

        return redirect("/hq/market/drives/{$drive->id}");
    }

    public function drive(Request $request, Drive $drive, Drives $drives): Response
    {
        $me = $request->user();
        $write = $this->access->may($me, 'market.write');
        abort_unless($write || $drive->driver_id === $me->id, 404);
        $drive->load(['driver', 'orders.buyer.area', 'orders.place.area', 'orders.lines']);

        return Inertia::render('market/Drive', [
            'drive' => ['id' => $drive->id, 'driver' => $drive->driver->name, 'day' => $drive->day->toDateString(), 'car' => $drive->car, 'state' => $drive->state], 'loads' => $drives->loads($drive),
            'stops' => $drive->orders->map(fn (Order $one): array => [...$one->toPage(), 'buyer' => $one->buyer->name, 'kind' => $one->buyer->kind, 'phone' => $one->buyer->phone, ...$one->door(), 'taken' => $one->taken_by, 'sign' => $one->sign]), 'can' => $write,
        ]);
    }

    public function dropDrive(Request $request, Drive $drive, Drives $drives): RedirectResponse
    {
        $this->try(fn () => $drives->cancel($request->user(), $drive));

        return redirect('/hq/market/orders')->with('notice', 'This car does not go');
    }

    public function fetch(Request $request, Drive $drive, Drives $drives): RedirectResponse
    {
        $this->mayDrive($request, $drive);
        $data = $request->validate(Answers::rules('load'), Answers::SAY);
        $this->try(fn () => $drives->load($request->user(), $drive, $data['offer'], (int) $data['amount']));

        return back();
    }

    public function hand(Request $request, Order $order, Drives $drives): RedirectResponse
    {
        $this->mayDrive($request, $order->drive);
        $data = $request->validate(Answers::rules('hand'), Answers::SAY);
        $this->try(fn () => $drives->hand($request->user(), $order, ['lines' => $data['lines'], 'proof' => $data['proof'], 'name' => $data['name'], 'sign' => $data['sign'] ?? null]));

        return back()->with('notice', 'Handed over. The bill is ready');
    }

    public function closed(Request $request, Order $order, Drives $drives): RedirectResponse
    {
        $this->mayDrive($request, $order->drive);
        $this->try(fn () => $drives->closed($request->user(), $order));

        return back()->with('notice', 'The food comes back. The order waits for another car');
    }

    private function mayDrive(Request $request, ?Drive $drive): void
    {
        abort_unless($this->access->may($request->user(), 'market.write') || ($drive !== null && $drive->driver_id === $request->user()->id), 404);
    }

    public function priceList(Request $request, Produce $produce, Prices $farmers): Response
    {
        $now = $this->prices->today();
        $farm = $farmers->today();
        $next = SalePrice::query()->whereIn('state', ['asks', 'agreed'])->where(fn ($query) => $query->where('state', 'asks')->orWhere('from_on', '>', today()->toDateString()))->orderBy('from_on')->get()->groupBy('product');

        $else = [];
        foreach (DB::select('SELECT DISTINCT ON (product) product, place, cents, day FROM market_elsewhere WHERE day > ? ORDER BY product, day DESC, created_at DESC', [today()->subDays(60)->toDateString()]) as $one) {
            $else[$one->product] = ['place' => $one->place, 'cents' => (int) $one->cents, 'day' => $one->day];
        }

        return Inertia::render('market/Prices', [
            'products' => array_map(fn (array $one): array => ['key' => $one['key'], 'name' => $one['name']['en'], 'picture' => $one['picture'], 'unit' => $one['unit'], 'now' => $now[$one['key']] ?? null, 'farm' => $farm[$one['key']] ?? null, 'else' => $else[$one['key']] ?? null,
                'next' => isset($next[$one['key']]) ? ['from' => $next[$one['key']]->first()?->from_on->toDateString(), 'asks' => $next[$one['key']]->first()?->state === 'asks', 'cents' => $next[$one['key']]->pluck('cents', 'grade')] : null], $produce->all()),
            'today' => today()->toDateString(), 'can' => $this->access->may($request->user(), 'market.write'),
        ]);
    }

    public function setPrice(Request $request): RedirectResponse
    {
        $data = $request->validate(Answers::rules('price'), Answers::SAY);
        $this->try(fn () => $this->prices->ask($request->user(), $data['product'], array_map(intval(...), $data['cents']), Carbon::parse($data['from'])));

        return back()->with('notice', 'Another person agrees to it first');
    }

    /** What another market pays. A person writes it down with the place and the day. */
    public function elsewhere(Request $request): RedirectResponse
    {
        $data = $request->validate(Answers::rules('elsewhere'), Answers::SAY);
        DB::table('market_elsewhere')->insert(['id' => Str::uuid7()->toString(), ...$data, 'by_name' => $request->user()->name, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('notice', 'Written down');
    }

    public function charity(Request $request, Buyer $buyer, Gifts $gifts): RedirectResponse
    {
        $gifts->check($request->user(), $buyer, $request->validate(['charity' => 'required|string|min:4|max:40'], Answers::SAY)['charity']);

        return back()->with('notice', 'This charity can get food now');
    }

    public function gift(Request $request, Offer $offer, Gifts $gifts): RedirectResponse
    {
        $data = $request->validate(Answers::rules('gift'), Answers::SAY);
        $this->try(fn () => $gifts->give($request->user(), $offer, Buyer::findOrFail($data['charity']), Carbon::parse($data['day'])));

        return back()->with('notice', 'Good. Now it needs a car');
    }

    public function buyers(Request $request, Buyers $buyers): Response
    {
        $search = trim((string) $request->query('search'));
        $page = Buyer::query()->with('area')->whereIn('state', ['open', 'stopped'])->when($search !== '', fn ($query) => $query->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%'))->orderBy('name')->orderBy('id')->cursorPaginate(30)->withQueryString();
        $owes = DB::table('market_orders')->join('incomes', 'incomes.id', '=', 'market_orders.income_id')->whereIn('buyer_id', array_map(fn (Buyer $one): string => $one->id, $page->items()))->where('incomes.state', 'open')->whereNull('market_orders.paid_at')->groupBy('buyer_id')->selectRaw('buyer_id, sum(incomes.cents) AS cents, sum(incomes.cents) FILTER (WHERE pay_until < ?) AS late', [today()->toDateString()])->get()->keyBy('buyer_id');

        return Inertia::render('market/Buyers', [
            'buyers' => array_map(fn (Buyer $one): array => ['id' => $one->id, 'name' => $one->name, 'kind' => $one->kind, 'phone' => $one->phone, 'address' => $one->address, 'area' => $one->area->name, 'limit' => $one->limit_cents, 'asks' => $one->asks_cents, 'days' => $one->days, 'credit' => $one->credit_cents, 'state' => $one->state, 'charity' => $one->charity, 'checked' => $one->charity_by, 'owes' => (int) ($owes[$one->id]->cents ?? 0), 'late' => (int) ($owes[$one->id]->late ?? 0)], $page->items()),
            'next' => $page->nextPageUrl(), 'before' => $page->previousPageUrl(), 'search' => $search, 'kinds' => array_map(fn (array $one): array => ['name' => $one[0], 'picture' => $one[2]], Buyer::KINDS), 'nation' => ['id' => Area::nation()->id, 'name' => Area::nation()->name, 'level' => 'nation'], 'invite' => $request->session()->get('invite'),
        ]);
    }

    public function addBuyer(Request $request, Buyers $buyers): RedirectResponse
    {
        $data = $request->validate(Answers::rules('buyer'), Answers::SAY);
        $phone = Phone::clean($data['phone']) ?? throw ValidationException::withMessages(['phone' => 'Write a phone number like 082 123 4567.']);
        [, $link] = $this->try(fn () => $buyers->open($request->user(), Area::findOrFail($data['area']), ['name' => $data['name'], 'kind' => $data['kind'], 'person' => $data['person'], 'phone' => $phone, 'email' => $data['email'] ?? null, 'address' => $data['address'], 'days' => (int) $data['days']], (int) $data['limit']));

        return back()->with('notice', 'The buyer is here')->with('invite', $link);
    }

    public function limit(Request $request, Buyer $buyer, Buyers $buyers): RedirectResponse
    {
        $limit = (int) $request->validate(['limit' => 'required|integer|between:0,10000000000'], Answers::SAY)['limit'];
        $less = $limit < $buyer->limit_cents;
        $buyers->askLimit($request->user(), $buyer, $limit);

        return back()->with('notice', $less ? 'The limit is smaller now' : 'Another person agrees to it first');
    }

    public function stopBuyer(Request $request, Buyer $buyer, Buyers $buyers): RedirectResponse
    {
        $data = $request->validate(['stop' => 'required|boolean', 'why' => 'required_if:stop,true|nullable|string|max:200'], Answers::SAY);
        $buyers->stop($request->user(), $buyer, (bool) $data['stop'], $data['why'] ?? null);

        return back()->with('notice', $data['stop'] ? 'This buyer cannot order now' : 'This buyer can order again');
    }

    public function claimPhoto(Claim $claim, Claims $claims): StreamedResponse
    {
        return Storage::response($claims->photo($claim) ?? abort(404), null, ['Cache-Control' => 'private, max-age=600']);
    }

    /** What was sold, what farmers got for it, and what was lost. From the nation to a ward. */
    public function numbers(Request $request, Produce $produce): Response
    {
        $me = $request->user();
        $paths = array_values(array_unique([...$this->access->where($me, 'reports.see'), ...$this->access->where($me, 'market.write'), ...$this->access->where($me, 'payments.see')]));
        $area = $request->query('area') === null ? Area::query()->whereIn('path', $paths)->orderByRaw('length(path)')->firstOrFail() : Area::findOrFail((string) $request->query('area'));
        abort_unless(array_any($paths, fn (string $one): bool => $area->isIn($one)), 404);
        $from = today()->startOfMonth()->subMonths(5)->toDateString();
        $sums = 'sum(offered) AS offered, sum(sold) AS sold, sum(refused) AS refused, sum(given) AS given, sum(thrown) AS thrown, sum(cents) AS cents, sum(cost) AS cost';
        $in = fn () => DB::table('market_months')->where('market_months.area_path', 'like', $area->path.'%')->where('month', '>=', $from);
        $names = array_column($produce->all(), null, 'key');
        $ints = fn (object $one): array => array_map(intval(...), array_intersect_key((array) $one, array_flip(['offered', 'sold', 'refused', 'given', 'thrown', 'cents', 'cost'])));
        // Kilos and eggs are never added up. So only money stands next to a month and an area.
        $money = 'sum(cents) AS cents, sum(cost) AS cost';
        $months = $in()->groupBy('month')->orderBy('month')->selectRaw("month, {$money}")->get()->keyBy('month');
        $below = Area::query()->where('parent_id', $area->id)->get()->keyBy('path');
        $depth = strlen($area->path) + 37;

        return Inertia::render('market/Numbers', [
            'area' => ['id' => $area->id, 'name' => $area->name], 'line' => $area->line()->filter(fn (Area $one): bool => array_any($paths, fn (string $path): bool => $one->isIn($path)))->values()->map(fn (Area $one): array => ['id' => $one->id, 'name' => $one->name]),
            'months' => array_map(function (int $back) use ($months, $ints): array {
                $month = today()->startOfMonth()->subMonths($back)->toDateString();

                return ['month' => $month, ...(isset($months[$month]) ? $ints($months[$month]) : ['cents' => 0, 'cost' => 0])];
            }, [5, 4, 3, 2, 1, 0]),
            'products' => $in()->groupBy('product')->orderByRaw('sum(cents) DESC')->limit(100)->selectRaw("product, {$sums}")->get()->map(fn (object $one): array => ['name' => $names[$one->product]['name']['en'] ?? 'Food', 'picture' => $names[$one->product]['picture'] ?? 'crate', 'unit' => $names[$one->product]['unit'] ?? 'kg', ...$ints($one)]),
            'below' => $below->isEmpty() ? [] : $in()->whereRaw('length(market_months.area_path) >= ?', [$depth])->groupByRaw('left(market_months.area_path, '.$depth.')')->orderByRaw('sum(cents) DESC')->limit(60)->selectRaw("left(market_months.area_path, {$depth}) AS path, {$money}")->get()->filter(fn (object $one): bool => isset($below[$one->path]))->values()->map(fn (object $one): array => ['id' => $below[$one->path]->id, 'name' => $below[$one->path]->name, ...$ints($one)]),
        ]);
    }
}
