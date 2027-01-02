<?php

use App\Models\User;
use App\Platform\Field\YesParts;
use App\Platform\People\Access;
use App\Platform\People\Assignment;
use App\Platform\Settings\Settings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Crops\Crop;
use Modules\Crops\Farm;
use Modules\Farmers\Farmer;
use Modules\Market\Buyer;
use Modules\Market\Buyers;
use Modules\Market\Contract;
use Modules\Market\Contracts;
use Modules\Market\Gifts;
use Modules\Market\Joining;
use Modules\Market\Order;
use Modules\Market\Paying;
use Modules\Market\Standing;
use Modules\Market\Stock;
use Modules\Market\Story;
use Modules\Market\Wrong;

beforeEach(function (): void {
    marketDay($this);
    $this->contracts = app(Contracts::class);
    $this->terms = fn (array $more = []): array => ['product' => $this->spinach, 'grade' => 'A', 'amount' => 40, 'weekday' => 5, 'from' => '2027-02-11', 'to' => '2027-04-30', ...$more];
    /** From the wish to the yes of the buyer. */
    $this->agree = function (Buyer $buyer, array $more = [], int $cents = 1800): Contract {
        $one = $this->contracts->want(($this->who)($buyer), $buyer, ($this->terms)($more));
        $this->contracts->price($this->kagiso, $one, $cents);
        $this->contracts->decide($this->johan, $one, true, null);
        $this->contracts->answer(($this->who)($buyer), $one, true);

        return $one->refresh();
    };
    $this->form = ['name' => 'Zola Corner', 'kind' => 'shop', 'person' => 'Zola', 'phone' => '082 700 1234', 'address' => '4 Long Street', 'area' => $this->at['region']->id];
});

it('shows everybody what there is, without a name and without signing in', function (): void {
    ($this->bring)(40);
    $page = $this->get('/market')->assertOk()->assertInertia(fn (Page $page) => $page->component('market/Door', false)->has('goods', 1)->where('goods.0.amount', 40)->where('goods.0.from', 2000));
    expect($page->getContent())->not->toContain('Farmer 1');
});

it('lets a buyer join with a phone, and order only after a yes', function (): void {
    ($this->bring)(40);
    $this->post('/market/join', [...$this->form, 'address' => ''])->assertSessionHasErrors('address');
    $this->post('/market/join', $this->form)->assertRedirect('/market/join/code');
    $code = session('demo-code');
    expect(Buyer::count())->toBe(0);
    $this->post('/market/join/code', ['code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
    $this->post('/market/join/code', ['code' => $code])->assertRedirect('/shop');
    $buyer = Buyer::sole();
    expect($buyer)->state->toBe('asks')->joined->toBeTrue()->limit_cents->toBe(0)->and(auth()->user()->name)->toBe('Zola');
    $line = [...($this->want)(5), 'price' => 2000];
    $this->post('/shop/orders', ['day' => '2027-02-11', 'lines' => [$line]])->assertSessionHasErrors(['work' => 'We still look at your shop. You hear from us soon.']);

    Cache::flush();
    $this->actingAs($this->kagiso)->get('/hq/yes?kind=buyer')->assertInertia(fn (Page $page) => $page->where('items.0.title', 'Zola Corner wants to buy'));
    $this->post("/hq/yes/buyer/{$buyer->id}", ['yes' => true])->assertSessionHasNoErrors();
    expect($buyer->refresh())->state->toBe('open')->asks_cents->toBe(Joining::START);
    $this->actingAs($this->johan)->post("/hq/yes/limit/{$buyer->id}", ['yes' => true])->assertSessionHasNoErrors();
    $this->actingAs(($this->who)($buyer))->post('/shop/orders', ['day' => '2027-02-11', 'lines' => [$line]])->assertSessionHasNoErrors();
    expect(Order::count())->toBe(1);

    // The same phone again is the same buyer.
    auth()->logout();
    $this->post('/market/join', $this->form);
    $this->post('/market/join/code', ['code' => session('demo-code')])->assertRedirect('/shop');
    expect(Buyer::count())->toBe(1);
});

it('does not pay for thousands of messages to strangers', function (): void {
    foreach (range(1, 20) as $n) {
        $this->post('/market/join', [...$this->form, 'phone' => '0827001'.str_pad((string) $n, 3, '0', STR_PAD_LEFT)]);
    }
    $this->withoutMiddleware(ThrottleRequests::class);
    $this->post('/market/join', [...$this->form, 'phone' => '0827009999'])->assertSessionHasErrors('phone');
});

it('erases who never became a buyer, and keeps a farmer with the same phone', function (): void {
    $both = app(Joining::class)->join([...$this->form, 'phone' => '+27827001234']);
    Assignment::create(['user_id' => $both->id, 'role' => 'farmer', 'area_id' => $this->at['ward']->id]);
    $only = app(Joining::class)->join([...$this->form, 'phone' => '+27827005678']);
    $this->travel(91)->days();
    expect(app(Joining::class)->eraseOld())->toBe(2)->and(Buyer::count())->toBe(0)->and(User::find($only->id))->toBeNull()->and(User::find($both->id))->not->toBeNull();
});

it('gives a shop more people and more doors', function (): void {
    ($this->bring)(40);
    $buyer = ($this->buyer)('One');
    $boss = ($this->who)($buyer);
    $this->actingAs($boss)->post('/shop/people', ['name' => 'Neo', 'phone' => '082 700 7777'])->assertSessionHasNoErrors()->assertSessionHas('invite');
    $neo = User::where('name', 'Neo')->sole();
    $this->post('/shop/places', ['name' => 'Second shop', 'address' => '9 Hill Road', 'area' => $this->at['otherRegion']->id])->assertSessionHasNoErrors();
    $place = $buyer->places()->sole();
    $this->actingAs($neo)->get('/shop/account')->assertInertia(fn (Page $page) => $page->where('boss', false)->has('people', 2));
    $this->post('/shop/people', ['name' => 'X y', 'phone' => '082 700 8888'])->assertForbidden();
    $this->post('/shop/orders', ['day' => '2027-02-11', 'place' => $place->id, 'lines' => [[...($this->want)(5), 'price' => 2000]]])->assertSessionHasNoErrors();
    expect(Order::sole()->load(['buyer.area', 'place.area'])->door())->toBe(['address' => '9 Hill Road', 'area' => 'Region 8']);
    // The door of somebody else is not a door for this shop.
    $other = ($this->buyer)('Two');
    $this->actingAs(($this->who)($other))->post('/shop/orders', ['day' => '2027-02-11', 'place' => $place->id, 'lines' => [[...($this->want)(5), 'price' => 2000]]])->assertSessionHasErrors('work');
    $this->delete("/shop/places/{$place->id}")->assertNotFound();
    $this->actingAs($boss)->delete("/shop/people/{$neo->id}")->assertSessionHasNoErrors();
    expect(app(Access::class)->may($neo->refresh(), 'market.buy'))->toBeFalse();
});

it('needs three people for a contract, and then brings it each week at its own price', function (): void {
    $buyer = ($this->buyer)('School', 10000);
    $one = $this->contracts->want(($this->who)($buyer), $buyer, ($this->terms)());
    expect($one->times())->toBe(12)->and(fn () => $this->contracts->answer(($this->who)($buyer), $one, true))->toThrow(Wrong::class);
    $this->actingAs($this->kagiso)->post("/hq/market/contracts/{$one->id}/price", ['cents' => 1100])->assertSessionHasNoErrors();
    $waits = app(YesParts::class)->find('contract')->waiting($this->johan, 5);
    expect($waits[0]['warn'])->toBe('Farmers get as much as the buyer pays, or more.')->and($waits[0]['cents'])->toBe(12 * 40 * 1100);
    $this->post("/hq/market/contracts/{$one->id}/price", ['cents' => 1800])->assertSessionHasNoErrors();
    expect(app(YesParts::class)->find('contract')->waiting($this->johan, 5)[0]['warn'])->toBe('In 11 weeks less grows than we promise.');
    $this->actingAs($this->johan)->post("/hq/yes/contract/{$one->id}", ['yes' => true])->assertSessionHasNoErrors();
    $this->actingAs(($this->who)($buyer))->get('/shop/contracts')->assertInertia(fn (Page $page) => $page->where('contracts.0.cents', 1800)->where('contracts.0.state', 'offered'));
    $this->post("/shop/contracts/{$one->id}/answer", ['yes' => true])->assertSessionHasNoErrors();

    // Friday. The contract comes before what somebody only likes to have, and it may go over the small limit.
    ($this->bring)(50);
    Standing::create(['buyer_id' => ($this->buyer)('Shop')->id, 'product' => $this->spinach, 'grade' => 'A', 'amount' => 40, 'weekday' => 5, 'by_name' => 'x']);
    expect($this->contracts->orders())->toBe(1)->and($this->orders->weekly())->toBe(1)->and($this->contracts->orders())->toBe(0);
    $order = Order::where('buyer_id', $buyer->id)->sole();
    expect($order->cents)->toBe(40 * 1800)->and($order->lines->first()->contract_id)->toBe($one->id);
    ($this->deliver)($order);
    expect($this->contracts->brought([$one->id]))->toBe([$one->id => 40])->and($this->contracts->broughtFrom($one))->toBe([$this->at['region']->path => 40]);
    foreach (['', '?show=old', "/{$one->id}"] as $path) {
        $this->actingAs($this->kagiso)->get("/hq/market/contracts{$path}")->assertOk();
    }
});

it('compares a contract with what grows, and shares it between the regions', function (): void {
    foreach ([[$this->at['ward'], 300], [$this->at['farWard'], 100]] as [$ward, $kg]) {
        DB::table('ward_harvest')->insert(['area_id' => $ward->id, 'area_path' => $ward->path, 'crop_id' => substr($this->spinach, 5), 'week' => '2027-03-08', 'kg' => $kg, 'farmers' => 2]);
    }
    $one = ($this->agree)(($this->buyer)('School'), ['amount' => 200]);
    expect(DB::table('contract_parts')->orderByDesc('amount')->pluck('amount')->all())->toBe([150, 50]);
    $week = collect($this->contracts->outlook($this->spinach, Carbon::parse('2027-02-11'), Carbon::parse('2027-04-30')))->firstWhere('week', '2027-03-08');
    expect($week)->toBe(['week' => '2027-03-08', 'comes' => 400, 'promised' => 200])->and($this->contracts->short())->toMatchArray(['week' => '2027-02-22', 'missing' => 200]);
    $this->contracts->end($this->kagiso, $one, 'The school closed');
    expect($this->contracts->short())->toBeNull();
});

it('gives food to a charity that somebody looked up, with a signature and without a bill', function (): void {
    $offer = ($this->bring)(30);
    $home = ($this->buyer)('Hope Home', kind: 'charity');
    expect(fn () => app(Gifts::class)->give($this->kagiso, $offer, $home, $this->day))->toThrow(Wrong::class, 'public register');
    $this->actingAs($this->kagiso)->post("/hq/market/buyers/{$home->id}/charity", ['charity' => '000-000 NPO'])->assertSessionHasNoErrors();
    $this->post("/hq/market/loads/{$offer->number}/gift", ['charity' => $home->id, 'day' => '2027-02-11'])->assertSessionHasNoErrors();
    $order = ($this->deliver)(Order::sole());
    expect($order)->gift->toBeTrue()->due->toBe(0)->income_id->toBeNull()->taken_by->toBe('Ayanda')->and($offer->refresh()->left)->toBe(0)
        ->and(DB::table('market_months')->first())->given->toBe(30)->sold->toBe(0)->cents->toBe(0);
});

it('tells where food comes from, and that waiting days were kept', function (): void {
    $offer = ($this->bring)(30);
    $farmer = Farmer::query()->first();
    $planting = app(Farm::class)->plant($this->sipho, $farmer->load('area'), Crop::where('key', 'spinach')->sole(), ['planted_on' => '2026-12-20', 'plants' => 100]);
    DB::table('crop_diary')->insert(['id' => Str::uuid7(), 'planting_id' => $planting->id, 'farmer_id' => $farmer->id, 'kind' => 'spray', 'on_day' => '2027-02-01', 'spray' => 'Soap water', 'wait_days' => 3, 'by_name' => 'x']);
    $page = $this->get("/slip/{$offer->number}")->assertInertia(fn (Page $page) => $page->where('facts.0.title', 'Soap water was used')->where('facts.0.ok', true));
    expect($page->getContent())->not->toContain($farmer->name);
    $order = ($this->deliver)($this->orders->book(null, $buyer = ($this->buyer)('One'), [($this->want)(10)], $this->day));
    $file = $this->actingAs(($this->who)($buyer))->get('/shop/food-safety.csv')->assertOk()->streamedContent();
    expect($file)->toContain($order->number)->toContain('Soap water was used. The 3 waiting days were kept')->toContain('not measured')->not->toContain($farmer->name);
    app(Stock::class)->stop($this->kagiso, $offer, 'Bad smell');
    $this->get("/slip/{$offer->number}")->assertInertia(fn (Page $page) => $page->where('facts.1.key', 'stopped'));
    expect(Story::cell('=1+1'))->toBe("'=1+1");
    $this->get('/shop/list.csv')->assertOk();
});

it('takes a payment only from the service itself, and never the example in production', function (): void {
    ($this->bring)(30);
    $buyer = ($this->buyer)('One');
    $order = ($this->deliver)($this->orders->book(null, $buyer, [($this->want)(10)], $this->day));
    $this->actingAs(($this->who)($buyer))->post("/shop/orders/{$order->id}/pay")->assertSessionHasErrors('work');
    app(Settings::class)->put('market.pay-example', true);
    $pay = $this->post("/shop/orders/{$order->id}/pay")->headers->get('Location');
    expect($order->refresh()->bill())->toBe('open');
    $this->post($pay)->assertRedirect("/shop/orders/{$order->id}");
    expect($order->refresh()->bill())->toBe('paid')->and($order->income->state)->toBe('open')->and(app(Buyers::class)->owes($buyer))->toBe(0);
    app()->detectEnvironment(fn (): string => 'production');
    expect(app(Paying::class)->service())->toBeNull();
});
