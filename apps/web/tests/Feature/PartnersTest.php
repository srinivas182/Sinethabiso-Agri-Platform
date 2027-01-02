<?php

use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Alerts\FindAlerts;
use Modules\Market\Offer;
use Modules\Market\Order;
use Modules\Partners\Address;
use Modules\Partners\Hook;
use Modules\Partners\Partner;
use Modules\Partners\Partners;
use Modules\Partners\Send;
use Modules\Partners\Sending;
use Modules\Partners\Wrong;

beforeEach(function (): void {
    marketDay($this);
    app(ModuleManager::class)->switch('partners', true);
    Address::$looks = fn (string $host): array => $host === 'inside.example' ? ['10.0.0.5'] : ['93.184.215.14'];
    $this->hq = person('platform-hq', Area::nation(), 'Hannah');
    $this->shop = ($this->buyer)('Fresh Corner');
    $this->link = fn (array $may = ['stock', 'orders', 'book', 'trace'], int $minute = 60): array => app(Partners::class)->add($this->hq, ['name' => 'Till', 'buyer' => $this->shop->id, 'may' => $may, 'minute' => $minute]);
    $this->line = ['product' => $this->spinach, 'grade' => 'A', 'amount' => 10, 'price_cents' => 2000];
    $this->order = fn (string $key, string $word, array $more = []) => $this->withHeaders(['Idempotency-Key' => $word])->withToken($key)->postJson('/api/v1/partner/orders', ['day' => '2027-02-11', 'lines' => [$this->line], ...$more]);
});
afterEach(fn () => Address::$looks = null);

it('shows a key once and keeps only its print', function (): void {
    $this->actingAs($this->hq)->post('/hq/integrations/partners', ['name' => 'Till', 'buyer' => $this->shop->id, 'may' => ['stock'], 'minute' => 60])->assertSessionHasNoErrors();
    $partner = Partner::sole();
    $key = session('partner-key');
    $this->get("/hq/integrations/partners/{$partner->id}")->assertInertia(fn (Page $page) => $page->component('partners/Show', false)->where('fresh', $key));
    expect($this->get("/hq/integrations/partners/{$partner->id}")->getContent())->not->toContain($key)->and(json_encode($partner->getAttributes()))->not->toContain($key);
    $this->withToken($key)->getJson('/api/v1/partner/me')->assertOk()->assertJson(['buyer' => 'Fresh Corner', 'may' => ['stock']]);
    // A new key ends the old one. A stopped one ends at once.
    $new = app(Partners::class)->change($this->hq, $partner);
    $this->withToken($key)->getJson('/api/v1/partner/me')->assertUnauthorized();
    $this->withToken($new)->getJson('/api/v1/partner/orders')->assertForbidden();
    app(Partners::class)->stop($this->hq, $partner, true);
    $this->withToken($new)->getJson('/api/v1/partner/me')->assertUnauthorized();
    $this->actingAs($this->kagiso)->get('/hq/integrations/partners')->assertForbidden();
});

it('needs a buyer for everything about orders', function (): void {
    expect(fn () => app(Partners::class)->add($this->hq, ['name' => 'x', 'buyer' => null, 'may' => ['book'], 'minute' => 60]))->toThrow(Wrong::class);
});

it('sells to a computer like to a person, and the same order only once', function (): void {
    ($this->bring)(30);
    [, $key] = ($this->link)();
    $this->withToken($key)->getJson('/api/v1/partner/stock')->assertOk()->assertJsonPath('food.0.there', 30)->assertJsonPath('food.0.price_cents', 2000);
    $this->withToken($key)->postJson('/api/v1/partner/orders', ['day' => '2027-02-11', 'lines' => [$this->line]])->assertStatus(422);
    $first = ($this->order)($key, 'order-0001', ['your_number' => 'PO-1'])->assertCreated()->assertJsonPath('total_cents', 20000)->assertJsonPath('your_number', 'PO-1')->json('number');
    ($this->order)($key, 'order-0001', ['your_number' => 'PO-1'])->assertCreated()->assertHeader('Idempotent-Replay', 'true')->assertJsonPath('number', $first);
    ($this->order)($key, 'order-0001', ['your_number' => 'PO-2'])->assertStatus(409);
    expect(Order::count())->toBe(1)->and((int) Offer::sum('left'))->toBe(20);
    // A "no" books nothing, and the same word can be used again.
    $this->line['amount'] = 25;
    ($this->order)($key, 'order-0002')->assertStatus(409)->assertJsonPath('message', 'Somebody was faster. Only 20 kg of spinach are left for this day.');
    $this->line['amount'] = 5;
    ($this->order)($key, 'order-0002')->assertCreated();
    $this->withToken($key)->getJson('/api/v1/partner/orders')->assertJsonCount(2, 'orders');
    $this->withToken($key)->postJson("/api/v1/partner/orders/{$first}/cancel")->assertOk()->assertJsonPath('state', 'cancelled');
    $this->withToken($key)->postJson("/api/v1/partner/orders/{$first}/cancel")->assertStatus(409);
    $load = $this->withToken($key)->getJson('/api/v1/partner/loads/'.Offer::value('number'))->assertOk()->assertJsonPath('waiting_days_kept', true);
    expect($load->getContent())->not->toContain('Farmer 1');
});

it('never shows the orders of another buyer', function (): void {
    ($this->bring)(30);
    $order = $this->orders->book(null, ($this->buyer)('Two'), [($this->want)(5)], $this->day);
    [, $key] = ($this->link)();
    $this->withToken($key)->getJson("/api/v1/partner/orders/{$order->number}")->assertNotFound();
    $this->withToken($key)->postJson("/api/v1/partner/orders/{$order->number}/cancel")->assertNotFound();
});

it('has a limit, and a line for every call', function (): void {
    [$partner, $key] = ($this->link)(minute: 10);
    foreach (range(1, 10) as $n) {
        $this->withToken($key)->getJson('/api/v1/partner/me')->assertOk()->assertHeader('X-RateLimit-Remaining', (string) (10 - $n));
    }
    $this->withToken($key)->getJson('/api/v1/partner/me')->assertStatus(429)->assertHeader('Retry-After');
    expect(DB::table('partner_calls')->where('partner_id', $partner->id)->count())->toBe(11);
    $this->travel(61)->seconds();
    $this->withToken($key)->getJson('/api/v1/partner/me')->assertOk();
});

it('tells a partner with a signature, again until somebody answers, and never inside our own network', function (): void {
    [$partner] = ($this->link)();
    foreach (['http://shop.example/x', 'https://inside.example/x', 'https://127.0.0.1/x', 'https://[::1]/x', 'https://169.254.169.254/latest', 'https://shop.example:22/x', 'https://a:b@shop.example/'] as $bad) {
        expect(fn () => app(Partners::class)->hook($this->hq, $partner, $bad, ['booked']))->toThrow(Wrong::class);
    }
    $secret = app(Partners::class)->hook($this->hq, $partner, 'https://shop.example/hear', ['booked', 'cancelled']);
    ($this->bring)(30);
    Queue::fake();
    $order = $this->orders->book(null, $this->shop, [($this->want)(5)], $this->day);
    $send = Send::sole();
    Queue::assertPushed(Sending::class);
    expect($send)->step->toBe('booked')->and($send->body['order']['number'])->toBe($order->number);

    Http::fakeSequence()->push('', 500)->push('', 200);
    (new Sending($send->id))->handle(app(Address::class));
    expect($send->refresh())->tries->toBe(1)->done_at->toBeNull()->answer->toBe('Answer 500');
    // Too early: nothing goes out.
    (new Sending($send->id))->handle(app(Address::class));
    Http::assertSentCount(1);
    $this->travel(2)->minutes();
    (new Sending($send->id))->handle(app(Address::class));
    expect($send->refresh())->done_at->not->toBeNull()->next_at->toBeNull();
    Http::assertSent(fn (Sent $one): bool => $one->header('Tshala-Signature')[0] === Sending::sign($secret, $one->header('Tshala-Time')[0], $one->body()));

    // Somebody who never answers is switched off, and the office hears it.
    Hook::query()->update(['fails' => Sending::PATIENCE - 1]);
    $send->update(['next_at' => now(), 'done_at' => null, 'tries' => count(Sending::WAITS)]);
    Http::fake(fn () => Http::response('', 500));
    Http::swap(new Factory);
    Http::fake(['*' => Http::response('', 500)]);
    (new Sending($send->id))->handle(app(Address::class));
    expect(Hook::sole()->off_at)->not->toBeNull();
    $this->app->call([new FindAlerts, 'handle']);
    expect(DB::table('alerts')->where('user_id', $this->hq->id)->where('title', 'The computer of Till does not answer.')->exists())->toBeTrue();
});

it('explains itself to people and to programs', function (): void {
    $this->get('/partners')->assertInertia(fn (Page $page) => $page->component('partners/Guide', false)->has('calls', 8));
    $file = $this->getJson('/partners/openapi.json')->assertOk()->json();
    expect($file['openapi'])->toBe('3.1.0')->and(array_keys($file['paths']))->toContain('/orders', '/stock')->and($file['paths']['/orders']['post']['parameters'][0]['name'])->toBe('Idempotency-Key');
});

it('closes everything when the module is off', function (): void {
    [, $key] = ($this->link)();
    app(ModuleManager::class)->switch('partners', false);
    $this->withToken($key)->getJson('/api/v1/partner/me')->assertNotFound();
});
