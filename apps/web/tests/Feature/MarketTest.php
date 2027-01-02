<?php

use App\Models\User;
use App\Platform\Field\FieldParts;
use App\Platform\Field\ProofParts;
use App\Platform\Field\YesParts;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Alerts\FindAlerts;
use Modules\Budgets\Book;
use Modules\Crops;
use Modules\Farmers\Farmers;
use Modules\Market\Buyer;
use Modules\Market\Buyers;
use Modules\Market\Claim;
use Modules\Market\Claims;
use Modules\Market\Drives;
use Modules\Market\Offer;
use Modules\Market\Order;
use Modules\Market\Orders;
use Modules\Market\SalePrices;
use Modules\Market\Standing;
use Modules\Market\Stock;
use Modules\Market\Wrong;
use Modules\Payments\Prices;
use Modules\Weighing\Scale;

beforeEach(function (): void {
    $this->travelTo('2027-02-10 09:00'); // a Wednesday
    Storage::fake();
    foreach (['crops', 'weighing', 'payments', 'budgets', 'alerts', 'approvals', 'market', 'field-app'] as $module) {
        app(ModuleManager::class)->switch($module, true);
    }
    $this->at = places();
    $nation = Area::nation();
    $this->lerato = person('finance-manager', $nation, 'Lerato');
    $this->johan = person('payment-approver', $nation, 'Johan');
    $this->kagiso = person('market-manager', $nation, 'Kagiso');
    $this->sipho = person('field-officer', $this->at['ward'], 'Sipho');
    $this->busi = person('weighing-clerk', $this->at['ward'], 'Busi');
    $this->themba = person('quality-checker', $this->at['ward'], 'Themba');
    $this->sello = person('driver', $this->at['region'], 'Sello');
    app(Crops\StartContent::class)->add();
    Crops\Crop::query()->update(['published_at' => now()]);
    $this->spinach = 'crop:'.Crops\Crop::where('key', 'spinach')->value('id');
    $this->carrot = 'crop:'.Crops\Crop::where('key', 'carrot')->value('id');
    foreach ([$this->spinach, $this->carrot] as $product) {
        app(Prices::class)->ask($this->lerato, $product, ['A' => 1200, 'B' => 900, 'C' => 500], now()->subDays(30));
        app(Prices::class)->decide($this->johan, $product, true, null);
        app(SalePrices::class)->ask($this->kagiso, $product, ['A' => 2000, 'B' => 1500, 'C' => 800], today());
        app(SalePrices::class)->decide($this->johan, $product, true, null);
    }
    /** Food of one new farmer comes over the scale and to the market. */
    $this->bring = function (int $kilos, ?string $product = null, string $grade = 'A', ?Area $ward = null): Offer {
        static $n = 0;
        $ward ??= $this->at['ward'];
        $farmer = app(Farmers::class)->add($this->sipho, $ward, ['name' => 'Farmer '.++$n, 'phone' => '082 555 '.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'farms' => ['vegetables']]);
        $slip = app(Scale::class)->weigh($this->busi, $farmer, ['product' => $product ?? $this->spinach, 'crates' => [$kilos + 0.6], 'tare' => 0], now());
        app(Scale::class)->grade($this->themba, $slip, $grade, $grade === 'C' ? 'small' : null);

        return Offer::findOrFail(app(Scale::class)->load($this->busi, $ward, null, $product ?? $this->spinach, $grade)->number);
    };
    $this->buyer = function (string $name, int $limit = 100000000, ?Area $area = null, string $kind = 'shop'): Buyer {
        static $n = 0;
        [$buyer] = app(Buyers::class)->open($this->kagiso, $area ?? $this->at['region'], ['name' => $name, 'kind' => $kind, 'person' => "{$name} person", 'phone' => '+2782666'.str_pad((string) ++$n, 4, '0', STR_PAD_LEFT), 'email' => null, 'address' => '1 Main Road', 'days' => 7], 0);
        $buyer->update(['limit_cents' => $limit]);

        return $buyer->refresh();
    };
    $this->want = fn (int $amount, ?string $product = null, string $grade = 'A', int $off = 0): array => ['product' => $product ?? $this->spinach, 'grade' => $grade, 'off' => $off, 'amount' => $amount];
    $this->orders = app(Orders::class);
    $this->day = Carbon::parse('2027-02-11');
    $this->who = fn (Buyer $buyer): User => $buyer->people()->sole();
    /** From the booking to the hand-over. */
    $this->deliver = function (Order $order, ?int $got = null, ?string $why = null): Order {
        $drive = app(Drives::class)->plan($this->kagiso, ['driver' => $this->sello->id, 'day' => $order->day->toDateString(), 'car' => null, 'orders' => [$order->id]]);
        foreach (app(Drives::class)->loads($drive) as $one) {
            app(Drives::class)->load($this->sello, $drive, $one['number'], $one['amount']);
        }
        app(Drives::class)->hand($this->sello, $order->refresh(), ['lines' => $got === null ? [] : [['id' => $order->lines()->value('id'), 'got' => $got, 'why' => $why]], 'proof' => 'name', 'name' => 'Ayanda', 'sign' => null]);

        return $order->refresh();
    };
});

it('brings each load from the scale to the market, without the name of a farmer', function (): void {
    $offer = ($this->bring)(40);
    expect($offer)->total->toBe(40)->left->toBe(40)->farms->toBe(1)->cost->toBe(1200)->and($offer->good_until->toDateString())->toBe('2027-02-14');
    $buyer = ($this->buyer)('Fresh Corner');
    $page = $this->actingAs(($this->who)($buyer))->get('/shop')->assertOk()->assertInertia(fn (Page $page) => $page->component('market/Shop')->has('goods', 1)->where('goods.0.price', 2000)->where('goods.0.amount', 40)->where('first', '2027-02-11'));
    expect($page->getContent())->not->toContain('Farmer 1');
    // An office is not for buyers, and a shop not for others.
    $this->get('/home')->assertRedirect('/shop');
    $this->get('/hq/market')->assertForbidden();
    $this->actingAs($this->sipho)->get('/shop')->assertForbidden();
    // Food without a price is not shown.
    DB::table('market_prices')->delete();
    $this->actingAs(($this->who)($buyer))->get('/shop')->assertInertia(fn (Page $page) => $page->has('goods', 0));
});

it('never sells a kilo twice', function (): void {
    ($this->bring)(30);
    ($this->bring)(20);
    [$one, $two] = [($this->buyer)('One'), ($this->buyer)('Two')];
    $order = $this->orders->book(($this->who)($one), $one, [($this->want)(35)], $this->day);
    expect($order->cents)->toBe(70000)->and($order->lines[0]->picks)->toHaveCount(2)->and((int) Offer::sum('left'))->toBe(15);
    expect(fn () => $this->orders->book(($this->who)($two), $two, [($this->want)(16)], $this->day))->toThrow(Wrong::class, 'Only 15 kg of spinach are left')
        ->and((int) Offer::sum('left'))->toBe(15)->and(Order::count())->toBe(1);
    // Even a mistake in our program is stopped by the database.
    expect(fn () => DB::transaction(fn () => DB::table('market_offers')->update(['left' => DB::raw('"left" - 100')])))->toThrow(QueryException::class, 'market_left');
    // What is given back can be sold again.
    $this->orders->cancel(($this->who)($one), $order, null);
    expect((int) Offer::sum('left'))->toBe(50)->and(fn () => $this->orders->cancel(($this->who)($one), $order, null))->toThrow(Wrong::class);
});

it('takes what is near first, and then what is oldest', function (): void {
    $far = ($this->bring)(10, null, 'A', $this->at['farWard']);
    $this->travel(1)->days();
    $near = ($this->bring)(10);
    $buyer = ($this->buyer)('One');
    $order = $this->orders->book(null, $buyer, [($this->want)(12)], Carbon::parse('2027-02-12'));
    expect($order->lines[0]->picks->pluck('amount', 'offer')->all())->toEqual([$near->number => 10, $far->number => 2]);
    // What is too old on that day is not sold for that day.
    expect(fn () => $this->orders->book(null, $buyer, [($this->want)(8)], Carbon::parse('2027-02-15')))->toThrow(Wrong::class, 'Somebody was faster');
});

it('keeps the day, the price and the limit', function (): void {
    ($this->bring)(100);
    $buyer = ($this->buyer)('One', 100000);
    $who = ($this->who)($buyer);
    $send = fn (array $line, string $day = '2027-02-11') => $this->actingAs($who)->post('/shop/orders', ['day' => $day, 'lines' => [[...$line]]]);
    $send([...($this->want)(10), 'price' => 1900])->assertSessionHasErrors('work');
    $send([...($this->want)(10), 'price' => 2000], '2027-02-10')->assertSessionHasErrors('work');
    $send([...($this->want)(51), 'price' => 2000])->assertSessionHasErrors('work');
    $send([...($this->want)(40), 'price' => 2000])->assertSessionHasNoErrors();
    expect(app(Buyers::class)->free($buyer))->toBe(20000);
    $send([...($this->want)(11), 'price' => 2000])->assertSessionHasErrors(['work' => 'This is more than your limit. Now you can order for R 200.']);
    // In the afternoon tomorrow is too soon.
    $this->travelTo('2027-02-10 14:30');
    $send([...($this->want)(1), 'price' => 2000])->assertSessionHasErrors('work');
    $send([...($this->want)(1), 'price' => 2000], '2027-02-12')->assertSessionHasNoErrors();
    // The order of somebody else stays closed.
    $this->actingAs(($this->who)(($this->buyer)('Two')))->get('/shop/orders/'.Order::value('id'))->assertNotFound();
});

it('shares fairly what comes each week', function (): void {
    ($this->bring)(60);
    foreach ([['Big', 80], ['Middle', 30], ['Small', 10]] as [$name, $amount]) {
        Standing::create(['buyer_id' => ($this->buyer)($name)->id, 'product' => $this->spinach, 'grade' => 'A', 'amount' => $amount, 'weekday' => 5, 'by_name' => 'x']);
    }
    expect($this->orders->weekly())->toBe(3)->and(Order::with(['buyer', 'lines'])->get()->mapWithKeys(fn (Order $one): array => [$one->buyer->name => $one->lines[0]->amount])->all())->toEqual(['Big' => 25, 'Middle' => 25, 'Small' => 10])
        ->and(Order::value('day')->toDateString())->toBe('2027-02-12')->and(Standing::whereNotNull('said')->count())->toBe(2);
    // A second round on the same day makes nothing twice.
    expect($this->orders->weekly())->toBe(0);
});

it('makes a bill from what the buyer took, and the bank fits by its number', function (): void {
    ($this->bring)(50);
    $buyer = ($this->buyer)('Fresh Corner');
    $order = ($this->deliver)($this->orders->book(null, $buyer, [($this->want)(40)], $this->day), 35, 'bad');
    expect($order)->state->toBe('done')->due->toBe(70000)->taken_by->toBe('Ayanda')->and($order->income->cents)->toBe(70000)->and($order->pay_until->toDateString())->toBe('2027-02-17')->and($order->bill())->toBe('open')
        ->and(app(Book::class)->balances())->toMatchArray(['income.due' => 70000, 'income.sales' => -70000])
        ->and(DB::table('market_months')->first())->sold->toBe(35)->refused->toBe(5)->cents->toBe(70000)->cost->toBe(42000)->offered->toBe(50)
        ->and($order->drive->refresh()->state)->toBe('done');
    expect(fn () => app(Drives::class)->hand($this->sello, $order, ['lines' => [], 'proof' => 'name', 'name' => 'x', 'sign' => null]))->toThrow(Wrong::class, 'has this already');
    $trail = app(ProofParts::class)->find('sale')->trail($order->number);
    expect(collect($trail['checks'])->where('ok', false)->pluck('words')->all())->toBe(['The money did not come yet.']);

    // The bill is late, and a new order waits for the money.
    $this->travelTo('2027-02-20 09:00');
    $buyer->update(['limit_cents' => 60000]);
    ($this->bring)(50);
    expect($order->refresh()->bill())->toBe('late')->and(fn () => $this->orders->book(null, $buyer, [($this->want)(5)], Carbon::parse('2027-02-21')))->toThrow(Wrong::class, 'Pay a bill first');
});

it('makes a bill smaller when food was not good, also when it is paid already', function (): void {
    ($this->bring)(100);
    $buyer = ($this->buyer)('One');
    $who = ($this->who)($buyer);
    $order = ($this->deliver)($this->orders->book($who, $buyer, [($this->want)(20)], $this->day));
    $this->actingAs($who)->post("/shop/orders/{$order->id}/claims", ['line' => $order->lines[0]->id, 'amount' => 21, 'words' => 'All brown'])->assertSessionHasErrors('work');
    $this->post("/shop/orders/{$order->id}/claims", ['line' => $order->lines[0]->id, 'amount' => 5, 'words' => 'They were brown'])->assertSessionHasNoErrors();
    $claim = Claim::sole();
    expect(fn () => app(Claims::class)->decide($who, $claim, true, null))->toThrow(Wrong::class);
    Cache::flush();
    $this->actingAs($this->kagiso)->get('/hq/yes')->assertInertia(fn (Page $page) => $page->where('items.0.kind', 'claim')->where('items.0.warn', 'There is no photo.'));
    $this->post("/hq/yes/claim/{$claim->id}", ['yes' => true])->assertSessionHasNoErrors();
    expect($order->refresh())->due->toBe(30000)->and($order->income->cents)->toBe(30000)->and(app(Book::class)->balances()['income.due'])->toBe(30000)
        ->and(DB::table('market_months')->value('refused'))->toBe(5);

    // Paid: what we owe goes off the next bill, and the book stays right.
    $order->income->update(['state' => 'paid']);
    $second = app(Claims::class)->ask($who, $order, ['line' => $order->lines[0]->id, 'amount' => 2, 'words' => 'Two more'], null);
    app(Claims::class)->decide($this->kagiso, $second, true, null);
    expect($buyer->refresh()->credit_cents)->toBe(4000);
    $next = ($this->deliver)($this->orders->book($who, $buyer, [($this->want)(10)], $this->day));
    expect($next)->due->toBe(16000)->and($next->income->cents)->toBe(16000)->and($buyer->refresh()->credit_cents)->toBe(0);
    // 30 000 were paid. So the buyer still owes exactly the new bill.
    expect(app(Book::class)->balances()['income.due'] - 30000)->toBe(16000);

    $this->travel(3)->days();
    $this->actingAs($who)->post("/shop/orders/{$order->id}/claims", ['line' => $order->lines[0]->id, 'amount' => 1, 'words' => 'Too late'])->assertSessionHasErrors('work');
});

it('stops bad food everywhere, and tells who has it', function (): void {
    $bad = ($this->bring)(60);
    ($this->bring)(10, $this->carrot);
    [$one, $two] = [($this->buyer)('One'), ($this->buyer)('Two')];
    ($this->deliver)($this->orders->book(null, $one, [($this->want)(20)], $this->day));
    $open = $this->orders->book(null, $two, [($this->want)(15), ($this->want)(5, $this->carrot)], $this->day);
    $this->actingAs($this->kagiso)->post("/hq/market/loads/{$bad->number}/stop", ['why' => 'Spray too late'])->assertRedirect("/hq/market/loads/{$bad->number}");
    expect($bad->refresh())->state->toBe('stopped')->left->toBe(0)->and($open->refresh()->cents)->toBe(10000)->and($open->lines()->where('name', 'Spinach')->sole())->amount->toBe(0)->why->toBe('stopped');
    $this->get("/hq/market/loads/{$bad->number}")->assertInertia(fn (Page $page) => $page->has('who', 1)->where('who.0.name', 'One'));
    $this->app->call([new FindAlerts, 'handle']);
    expect(DB::table('alerts')->where('user_id', ($this->who)($one)->id)->value('title'))->toStartWith('Do not eat or sell the spinach')->and(DB::table('alerts')->where('user_id', ($this->who)($two)->id)->count())->toBe(0);
    $this->actingAs(($this->who)($one))->get('/shop')->assertInertia(fn (Page $page) => $page->has('warned', 1));
});

it('writes down what nobody bought', function (): void {
    [$one, $two] = [($this->bring)(10), ($this->bring)(20, $this->carrot)];
    $this->actingAs($this->kagiso)->post("/hq/market/loads/{$one->number}/cheaper", ['off' => 60])->assertSessionHasErrors('off');
    $this->post("/hq/market/loads/{$one->number}/cheaper", ['off' => 30])->assertSessionHasNoErrors();
    expect(app(SalePrices::class)->one($this->spinach, 'A', 30))->toBe(1400);
    $order = $this->orders->book(null, ($this->buyer)('One'), [($this->want)(4, null, 'A', 30)], $this->day);
    expect($order->cents)->toBe(5600);
    $this->post("/hq/market/loads/{$two->number}/close", ['how' => 'given', 'why' => 'Children home'])->assertSessionHasNoErrors();
    $this->travelTo('2027-02-15 00:20');
    app(Stock::class)->night();
    expect($one->refresh())->state->toBe('thrown')->and(DB::table('market_months')->where('product', $this->carrot)->value('given'))->toBe(20)->and(DB::table('market_months')->where('product', $this->spinach)->value('thrown'))->toBe(6);
});

it('needs two people for a price and for a limit', function (): void {
    expect(fn () => app(SalePrices::class)->decide($this->johan, $this->spinach, true, null))->toThrow(Wrong::class, 'decided already');
    $this->actingAs($this->kagiso)->post('/hq/market/prices', ['product' => $this->spinach, 'cents' => ['A' => 1000, 'B' => 800, 'C' => 400], 'from' => '2027-02-10'])->assertSessionHasNoErrors();
    expect(app(SalePrices::class)->one($this->spinach, 'A'))->toBe(2000);
    $waits = app(YesParts::class)->find('sale-price')->waiting($this->johan, 5);
    expect($waits[0]['warn'])->toBe('Farmers get as much as buyers pay, or more.')->and(app(YesParts::class)->find('sale-price')->waiting($this->kagiso, 5))->toBe([]);

    $buyer = ($this->buyer)('One', 50000);
    $this->post("/hq/market/buyers/{$buyer->id}/limit", ['limit' => 200000])->assertSessionHasNoErrors();
    expect($buyer->refresh())->limit_cents->toBe(50000)->asks_cents->toBe(200000);
    $this->actingAs($this->johan)->post("/hq/yes/limit/{$buyer->id}", ['yes' => true])->assertSessionHasNoErrors();
    expect($buyer->refresh())->limit_cents->toBe(200000)->asks_cents->toBeNull()->limit_by->toBe('Johan');
    // Less risk needs nobody.
    $this->actingAs($this->kagiso)->post("/hq/market/buyers/{$buyer->id}/limit", ['limit' => 1000])->assertSessionHasNoErrors();
    expect($buyer->refresh()->limit_cents)->toBe(1000);
});

it('works in the car without network, and only for the own car', function (): void {
    ($this->bring)(30);
    $order = $this->orders->book(null, ($this->buyer)('One'), [($this->want)(20)], $this->day);
    app(Drives::class)->plan($this->kagiso, ['driver' => $this->sello->id, 'day' => '2027-02-11', 'car' => 'White van', 'orders' => [$order->id]]);
    $parts = app(FieldParts::class);
    $drive = $parts->newsFor($this->sello, [])['bring']['value'][0];
    expect($drive['loads'][0]['amount'])->toBe(20)->and($drive['stops'][0]['buyer'])->toBe('One');
    $do = fn (User $who, string $about, array $data) => $parts->do("bring.{$about}", $who, ['drive' => $drive['id'], ...$data], now())['status'];
    $other = person('driver', $this->at['region'], 'Mandla');
    expect($do($other, 'load', ['offer' => $drive['loads'][0]['number'], 'amount' => 20]))->toBe('refused')
        ->and($do($this->sello, 'load', ['offer' => $drive['loads'][0]['number'], 'amount' => 18]))->toBe('done')->and($order->refresh()->state)->toBe('driving')
        ->and(fn () => $this->orders->cancel($this->kagiso, $order, 'x'))->toThrow(Wrong::class, 'on the way');
    // The door was closed: another car goes another time.
    expect($do($this->sello, 'closed', ['order' => $order->id]))->toBe('done')->and($order->refresh())->state->toBe('booked')->drive_id->toBeNull();
    $again = app(Drives::class)->plan($this->kagiso, ['driver' => $this->sello->id, 'day' => '2027-02-11', 'car' => null, 'orders' => [$order->id]]);
    $line = $order->lines[0]->id;
    $hand = ['drive' => $again->id, 'order' => $order->id, 'lines' => [['id' => $line, 'got' => 18, 'why' => 'missing']], 'proof' => 'sign', 'name' => 'Ayanda', 'sign' => 'M10 10L20 20'];
    expect($parts->do('bring.hand', $this->sello, [...$hand, 'sign' => null], now())['status'])->toBe('refused')->and($parts->do('bring.hand', $this->sello, $hand, now())['status'])->toBe('done')->and($order->refresh()->due)->toBe(36000);
});

it('shows a farmer what kind of place the food went to, and the nation what was earned', function (): void {
    ($this->bring)(30);
    ($this->deliver)($this->orders->book(null, ($this->buyer)('Sunrise', kind: 'school'), [($this->want)(30)], $this->day));
    $farmer = DB::table('farmers')->first();
    $user = User::factory()->create(['name' => 'Thandi']);
    DB::table('assignments')->insert(['id' => Str::uuid7(), 'user_id' => $user->id, 'role' => 'farmer', 'area_id' => $this->at['ward']->id]);
    DB::table('farmers')->where('id', $farmer->id)->update(['user_id' => $user->id]);
    $page = $this->actingAs($user)->get('/my/slips')->assertInertia(fn (Page $page) => $page->where('slips.0.went', ['kind' => 'school', 'place' => 'Region 7']));
    expect($page->getContent())->not->toContain('Sunrise');

    $this->actingAs($this->kagiso)->get('/hq/market/numbers')->assertInertia(fn (Page $page) => $page->component('market/Numbers')->where('products.0.sold', 30)->where('months.5.cents', 60000)->where('months.5.cost', 36000)->has('below', 1)->where('products.0.name', 'Spinach'));
    $manager = person('regional-manager', $this->at['region'], 'Nandi');
    $this->actingAs($manager)->get('/hq/market/numbers')->assertInertia(fn (Page $page) => $page->where('area.name', 'Region 7')->has('line', 1));
    $this->get('/hq/market/numbers?area='.Area::nation()->id)->assertNotFound();
    $this->get('/hq/market/orders')->assertForbidden();
});

it('opens every page of the office', function (): void {
    ($this->bring)(30);
    $buyer = ($this->buyer)('One');
    $order = $this->orders->book(null, $buyer, [($this->want)(20)], $this->day);
    $this->actingAs($this->kagiso);
    foreach (['', '/orders', '/orders?show=way', '/orders?show=late', '/orders?show=all', "/orders/{$order->id}", '/prices', '/buyers', '/buyers?search=on'] as $path) {
        $this->get("/hq/market{$path}")->assertOk();
    }
    $this->post('/hq/market/drives', ['driver' => $this->sello->id, 'day' => '2027-02-11', 'orders' => [$order->id]])->assertRedirect();
    $this->get("/hq/market/drives/{$order->refresh()->drive_id}")->assertOk()->assertInertia(fn (Page $page) => $page->has('loads', 1)->has('stops', 1));
    $this->post('/hq/market/buyers', ['name' => 'New shop', 'kind' => 'shop', 'person' => 'Zola', 'phone' => '082 777 0001', 'address' => '5 High Street', 'area' => $this->at['region']->id, 'days' => 7, 'limit' => 500000])->assertSessionHasNoErrors()->assertSessionHas('invite');
    expect(Buyer::where('name', 'New shop')->sole())->limit_cents->toBe(0)->asks_cents->toBe(500000);
    $this->actingAs(($this->who)($buyer));
    foreach (['', '/orders', "/orders/{$order->id}", '/weeks'] as $path) {
        $this->get("/shop{$path}")->assertOk();
    }
    $this->post('/shop/weeks', ['product' => $this->spinach, 'grade' => 'A', 'amount' => 10, 'weekday' => 1])->assertSessionHasNoErrors();
    $this->delete('/shop/weeks/'.Standing::value('id'))->assertSessionHasNoErrors();
});
