<?php

use App\Platform\History\HistoryEntry;
use App\Platform\Integrations\Catalog;
use App\Platform\Integrations\Connection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->actingAs(owner());
});

it('saves the keys encrypted, tests them, and never shows them again', function () {
    Http::fake(['api.brevo.com/*' => Http::response(['email' => 'a@b.c'])]);

    $this->put('/hq/integrations/brevo', ['api_key' => 'xkeysib-very-secret', 'sender' => 'office@example.com'])->assertSessionHas('notice', 'Brevo is connected');

    Http::assertSent(fn ($request) => $request->hasHeader('api-key', 'xkeysib-very-secret') && $request->method() === 'GET');
    expect(Connection::sole()->status)->toBe('works')
        ->and(DB::table('integration_connections')->value('credentials'))->not->toContain('very-secret')
        ->and(HistoryEntry::sole()->toJson())->not->toContain('very-secret');
    $this->get('/hq/integrations')->assertOk()->assertDontSee('very-secret');
});

it('keeps a saved secret when its field stays empty', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['verified_name' => 'X'])]);
    $this->put('/hq/integrations/whatsapp', ['phone_number_id' => '111', 'access_token' => 'first']);
    $this->put('/hq/integrations/whatsapp', ['phone_number_id' => '222', 'access_token' => '']);

    expect(Connection::sole()->credentials)->toBe(['phone_number_id' => '222', 'access_token' => 'first']);
});

it('says in plain words what is wrong', function (int $code, string $words) {
    Http::fake(['*' => Http::response([], $code)]);
    $this->put('/hq/integrations/paystack', ['secret_key' => 'sk_test_1']);

    expect(Connection::sole()->status)->toBe('fails')->and(Connection::sole()->message)->toContain($words);
})->with([[401, 'does not accept this key'], [404, 'does not know'], [429, 'Wait a minute'], [503, 'its side'], [418, 'code 418']]);

it('says so when the service does not answer', function () {
    Http::fake(fn () => throw new ConnectionException('secret detail'));
    $this->put('/hq/integrations/openweather', ['api_key' => 'k', 'sender' => 'a@b.c']);

    expect(Connection::sole()->message)->toContain('did not answer')->not->toContain('secret detail');
});

it('asks for each missing field by name', function () {
    $this->put('/hq/integrations/twilio', ['account_sid' => ''])
        ->assertSessionHasErrors(['account_sid' => 'Write the Account SID.', 'auth_token' => 'Write the Auth token.']);
    Http::assertNothingSent();
});

it('has a test that only reads, for every service that can be connected', function () {
    Http::fake(['*' => Http::response([])]);
    foreach (app(Catalog::class)->all() as $provider) {
        if ($provider->isReady()) {
            $keys = array_fill_keys(array_column($provider->fields, 'name'), '../value');
            expect(app($provider->tester)->test($keys)->works)->toBeTrue();
        }
    }
    Http::assertSent(fn ($request) => $request->method() === 'GET' && str_starts_with($request->url(), 'https://'));
    Http::assertNotSent(fn ($request) => $request->method() !== 'GET' || str_contains($request->url(), '/../'));
});

it('erases the keys, and writes that down', function () {
    Http::fake(['*' => Http::response([])]);
    $this->put('/hq/integrations/brevo', ['api_key' => 'k', 'sender' => 'a@b.c']);
    $this->delete('/hq/integrations/brevo');

    expect(Connection::count())->toBe(0)->and(HistoryEntry::where('action', 'integration.removed')->count())->toBe(1);
});

it('does not open a service that is not built yet', function () {
    $this->put('/hq/integrations/sage', ['x' => 'y'])->assertNotFound();
});
