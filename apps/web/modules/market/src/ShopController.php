<?php

namespace Modules\Market;

use App\Platform\Field\Produce;
use App\Platform\Field\WardParts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Pictures;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The shop, as a buyer sees it. A buyer sees only the own orders, and never the name of a farmer. */
class ShopController
{
    use Tries;

    public function __construct(private readonly Buyers $buyers, private readonly Orders $orders, private readonly SalePrices $prices, private readonly Stock $stock) {}

    private function me(Request $request): Buyer
    {
        return $this->buyers->of($request->user()) ?? abort(403);
    }

    public function index(Request $request, Produce $produce, WardParts $wards): Response
    {
        $buyer = $this->me($request);
        $first = Orders::first();
        $last = today()->addDays(Orders::AHEAD);
        $wanted = rescue(fn () => Carbon::parse((string) $request->query('day')), null, false);
        $day = $request->query('day') !== null && $wanted !== null && $wanted->betweenIncluded($first, $last) ? $wanted->startOfDay() : $first;
        $now = $this->prices->today();
        $before = Order::query()->where('buyer_id', $buyer->id)->where('state', '!=', 'gone')->with('lines')->orderByDesc('created_at')->first();

        return Inertia::render('market/Shop', [
            'buyer' => ['name' => $buyer->name, 'free' => $this->buyers->free($buyer), 'limit' => $buyer->limit_cents, 'open' => $buyer->state === 'open', 'place' => $buyer->address, 'new' => $buyer->state === 'asks'], 'places' => $buyer->places()->get(['id', 'name', 'address']), 'day' => $day->toDateString(), 'first' => $first->toDateString(), 'last' => $last->toDateString(),
            'goods' => collect($this->there($day))->map(fn (array $one): array => [...$one, 'price' => $this->prices->one($one['product'], $one['grade'], $one['off'], $now), 'full' => $this->prices->one($one['product'], $one['grade'], 0, $now)])
                ->filter(fn (array $one): bool => $one['price'] !== null)->values(),
            'usual' => $before?->lines->map(fn (Line $one): array => ['product' => $one->product, 'grade' => $one->grade, 'amount' => $one->asked])->values(),
            'soon' => $this->soon($buyer, $produce, $wards), 'late' => $this->late($buyer), 'warned' => $this->warned($buyer),
        ]);
    }

    /**
     * The same for every buyer. Some seconds old is fine: the booking itself looks at the real numbers.
     *
     * @return list<array<string, mixed>>
     */
    private function there(Carbon $day): array
    {
        return Cache::remember('market.there:'.$day->toDateString(), 10, fn (): array => array_values($this->stock->there($day)->map(fn (object $one): array => [
            'product' => $one->product, 'grade' => $one->grade, 'off' => (int) $one->off, 'name' => $one->called, 'picture' => $one->picture, 'unit' => $one->unit, 'amount' => (int) $one->amount, 'farms' => (int) $one->farms, 'newest' => $one->newest, 'until' => $one->until, 'photo' => $one->photo,
        ])->all()));
    }

    /**
     * What grows in the province of the buyer and is ready in the next weeks.
     *
     * @return list<array{name: string, picture: string, unit: string, weeks: array<string, int>}>
     */
    private function soon(Buyer $buyer, Produce $produce, WardParts $wards): array
    {
        $ids = array_values(array_filter(explode('/', $buyer->area_path)));
        $path = '/'.implode('/', array_slice($ids, 0, 2)).'/';

        return Cache::remember('market.soon:'.md5($path), 900, function () use ($path, $produce, $wards): array {
            $names = array_column($produce->all(), null, 'key');
            $all = [];
            foreach ($wards->comesTo($path, today()->addWeeks(4)) as $product => $weeks) {
                if (isset($names[$product]) && array_sum($weeks) >= 1) {
                    $all[] = ['name' => $names[$product]['name']['en'], 'picture' => $names[$product]['picture'], 'unit' => $names[$product]['unit'], 'weeks' => array_map(fn (float $one): int => (int) $one, $weeks)];
                }
            }
            usort($all, fn (array $one, array $other): int => array_sum($other['weeks']) <=> array_sum($one['weeks']));

            return array_slice($all, 0, 8);
        });
    }

    /** @return array{n: int, cents: int} */
    private function late(Buyer $buyer): array
    {
        $row = DB::table('market_orders')->join('incomes', 'incomes.id', '=', 'market_orders.income_id')->where('buyer_id', $buyer->id)->where('incomes.state', 'open')->whereNull('market_orders.paid_at')->where('pay_until', '<', today()->toDateString())->selectRaw('count(*) AS n, coalesce(sum(incomes.cents), 0) AS cents')->first();

        return ['n' => (int) $row?->n, 'cents' => (int) $row?->cents];
    }

    /** @return list<array{order: string, name: string, why: string}> Food that this buyer has and that must not be eaten */
    private function warned(Buyer $buyer): array
    {
        return array_values(DB::table('market_picks')->join('market_orders', 'market_orders.id', '=', 'market_picks.order_id')->join('market_offers', 'market_offers.number', '=', 'market_picks.offer')->where('buyer_id', $buyer->id)->where('market_orders.state', 'done')->where('market_orders.day', '>=', today()->subDays(30)->toDateString())->where('market_offers.state', 'stopped')
            ->distinct()->limit(10)->get(['market_orders.id', DB::raw("market_offers.name->>'en' AS name"), 'market_offers.why', 'market_orders.number'])->map(fn (object $one): array => ['order' => $one->id, 'name' => $one->name, 'why' => (string) $one->why])->all());
    }

    public function book(Request $request): RedirectResponse
    {
        $buyer = $this->me($request);
        $data = $request->validate(Answers::rules('book'), Answers::SAY);
        $order = $this->try(fn () => $this->orders->book($request->user(), $buyer, $data['lines'], Carbon::parse($data['day']), $data['note'] ?? null, place: isset($data['place']) ? Place::find($data['place']) : null));

        return redirect("/shop/orders/{$order->id}")->with('notice', 'Booked. It is yours now');
    }

    public function orders(Request $request): Response
    {
        $buyer = $this->me($request);
        $page = Order::query()->where('buyer_id', $buyer->id)->with(['lines', 'income'])->orderByDesc('day')->orderByDesc('id')->cursorPaginate(20);

        return Inertia::render('market/Orders', [
            'orders' => array_map(fn (Order $one): array => $one->toPage(), $page->items()), 'next' => $page->nextPageUrl(), 'before' => $page->previousPageUrl(),
            'money' => ['owes' => $this->buyers->owes($buyer), 'limit' => $buyer->limit_cents, 'credit' => $buyer->credit_cents, 'late' => $this->late($buyer)['cents']],
        ]);
    }

    public function order(Request $request, Order $order, Paying $paying): Response
    {
        $this->mine($request, $order);
        $order->load(['lines.picks.from.area', 'income', 'drive.driver', 'buyer.area', 'place.area']);

        return Inertia::render('market/Order', [
            'order' => $order->toPage(), 'buyer' => ['name' => $order->buyer->name, 'address' => $order->door()['address']], 'pays' => $paying->service() !== null, 'bill' => $order->income?->number, 'taken' => $order->taken_by, 'sign' => $order->sign, 'done' => $order->done_at?->toIso8601String(), 'driver' => $order->state === 'driving' ? $order->drive?->driver->name : null,
            'from' => $order->lines->flatMap(fn (Line $line) => $line->picks->map(fn (Pick $one): array => ['line' => $line->id, 'number' => $one->offer, 'ward' => $one->from->area->name, 'farms' => $one->from->farms, 'picked' => $one->from->picked_on->toDateString(), 'amount' => $one->got ?? $one->amount, 'stopped' => $one->from->state === 'stopped' ? $one->from->why : null]))->values(),
            'claims' => Claim::query()->where('order_id', $order->id)->orderBy('created_at')->get()->map(fn (Claim $one): array => $one->toPage()),
            'can' => ['cancel' => $order->state === 'booked', 'claim' => $order->state === 'done' && $order->done_at !== null && $order->done_at->gte(now()->subHours(Claims::HOURS))],
        ]);
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $this->mine($request, $order);
        $this->try(fn () => $this->orders->cancel($request->user(), $order, null));

        return back()->with('notice', 'The order is gone');
    }

    public function claim(Request $request, Order $order, Claims $claims, Pictures $pictures): RedirectResponse
    {
        $this->mine($request, $order);
        $data = $request->validate(Answers::rules('claim'), Answers::SAY);
        $photo = $request->hasFile('photo') ? $pictures->keep($request->file('photo'), 'claims', 1280) ?? throw ValidationException::withMessages(['photo' => 'This photo is broken. Take it again.']) : null;
        $this->try(fn () => $claims->ask($request->user(), $order, [...$data, 'amount' => (int) $data['amount']], $photo));

        return back()->with('notice', 'Thank you. We look at it');
    }

    public function weeks(Request $request, Produce $produce): Response
    {
        $buyer = $this->me($request);
        $names = array_column($produce->all(), null, 'key');
        $prices = $this->prices->today();

        return Inertia::render('market/Weeks', [
            'weekly' => Standing::query()->where('buyer_id', $buyer->id)->whereNull('ended_at')->orderBy('weekday')->orderBy('created_at')->get()->map(fn (Standing $one): array => ['id' => $one->id, 'name' => $names[$one->product]['name']['en'] ?? 'Food', 'picture' => $names[$one->product]['picture'] ?? 'crate', 'unit' => $names[$one->product]['unit'] ?? 'kg', 'grade' => $one->grade, 'amount' => $one->amount, 'weekday' => $one->weekday, 'said' => $one->said, 'price' => $prices[$one->product][$one->grade] ?? null]),
            'products' => collect($names)->filter(fn (array $one): bool => isset($prices[$one['key']]))->values()->map(fn (array $one): array => ['key' => $one['key'], 'name' => $one['name']['en'], 'picture' => $one['picture'], 'unit' => $one['unit'], 'prices' => $prices[$one['key']]]),
        ]);
    }

    public function addWeek(Request $request): RedirectResponse
    {
        $buyer = $this->me($request);
        $data = $request->validate(Answers::rules('weekly'), Answers::SAY);
        if (Standing::query()->where('buyer_id', $buyer->id)->whereNull('ended_at')->count() >= 50) {
            throw ValidationException::withMessages(['work' => 'This is a long list already. Take something away first.']);
        }
        Standing::create([...$data, 'buyer_id' => $buyer->id, 'by_name' => $request->user()->name]);

        return back()->with('notice', 'It comes each week now');
    }

    public function dropWeek(Request $request, Standing $standing): RedirectResponse
    {
        abort_unless($standing->buyer_id === $this->me($request)->id, 404);
        $standing->update(['ended_at' => now()]);

        return back()->with('notice', 'It does not come any more');
    }

    public function photo(Offer $offer): StreamedResponse
    {
        abort_unless($offer->photo_path !== null && Storage::exists($offer->photo_path), 404);

        return Storage::response($offer->photo_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    private function mine(Request $request, Order $order): void
    {
        abort_unless($order->buyer_id === $this->me($request)->id, 404);
    }
}
