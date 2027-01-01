<?php

use App\Models\User;
use App\Platform\History\HistoryEntry;
use App\Platform\Integrations\Connection;
use App\Platform\People\Area;
use App\Platform\People\Phone;
use App\Platform\SignIn\PhoneCodes;
use App\Platform\SignIn\SecondStep;
use App\Platform\SignIn\SendCode;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PragmaRX\Google2FA\Google2FA;

it('reads a number in every way people write it', function (string $text, ?string $clean): void {
    expect(Phone::clean($text))->toBe($clean);
})->with([
    ['082 123 4567', '+27821234567'], ['+27 (82) 123-4567', '+27821234567'], ['0027821234567', '+27821234567'], ['27821234567', '+27821234567'],
    ['+263771234567', '+263771234567'], ['082 123 456', null], ['82', null], ['hello', null], ['', null],
]);

it('signs a farmer in with six numbers, which work once', function (): void {
    User::factory()->create(['name' => 'Thandi', 'phone' => '+27821234567', 'email' => null, 'password' => null]);
    $code = $this->post('/sign-in/phone', ['phone' => '0821234567'])->assertRedirect('/sign-in/code')->getSession()->get('demo-code');
    expect($code)->toMatch('/^\d{6}$/');

    $this->post('/sign-in/code', ['code' => substr($code, 0, 3).' '.substr($code, 3)])->assertRedirect('/home');
    $this->assertAuthenticated();
    expect(app(PhoneCodes::class)->check('+27821234567', $code))->toBeFalse();
});

it('asks who it is when a family shares a phone', function (): void {
    $thandi = User::factory()->create(['name' => 'Thandi', 'phone' => '+27821234567']);
    User::factory()->create(['name' => 'Sizwe', 'phone' => '+27821234567']);
    $stranger = User::factory()->create(['name' => 'Stranger', 'phone' => '+27829999999']);
    $code = $this->post('/sign-in/phone', ['phone' => '0821234567'])->getSession()->get('demo-code');

    $this->post('/sign-in/code', ['code' => $code])->assertRedirect('/sign-in/who');
    $this->assertGuest();
    $this->post('/sign-in/who', ['id' => $stranger->id])->assertRedirect('/sign-in');
    $this->assertGuest();
    $this->post('/sign-in/who', ['id' => $thandi->id])->assertRedirect('/home');
    expect(auth()->id())->toBe($thandi->id);
});

it('says the same for a number we do not know, and sends nothing', function (): void {
    Queue::fake();
    $this->post('/sign-in/phone', ['phone' => '0821234567'])->assertRedirect('/sign-in/code')->assertSessionHasNoErrors();
    Queue::assertNothingPushed();
});

it('ends a code after five wrong tries', function (): void {
    User::factory()->create(['phone' => '+27821234567']);
    $code = $this->post('/sign-in/phone', ['phone' => '0821234567'])->getSession()->get('demo-code');
    foreach (range(1, 5) as $ignored) {
        $this->post('/sign-in/code', ['code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
    }
    $this->post('/sign-in/code', ['code' => $code])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('sends at most three codes in ten minutes', function (): void {
    foreach (range(1, 3) as $ignored) {
        $this->post('/sign-in/phone', ['phone' => '0821234567'])->assertSessionHasNoErrors();
    }
    $this->post('/sign-in/phone', ['phone' => '0821234567'])->assertSessionHasErrors(['phone' => 'farmer.signin.wait']);
});

it('sends the code by SMS, and never shows it on the page when SMS works', function (): void {
    Http::fake();
    Connection::create(['provider' => 'bulksms', 'credentials' => ['token_id' => 'a', 'token_secret' => 'b'], 'status' => 'works']);
    User::factory()->create(['phone' => '+27821234567']);

    expect($this->post('/sign-in/phone', ['phone' => '0821234567'])->getSession()->get('demo-code'))->toBeNull();
    Http::assertSent(fn ($request) => $request['to'] === '+27821234567' && preg_match('/\b\d{6}\b/', $request['body']) === 1);
});

it('never shows a code in production, and says plainly that SMS is missing', function (): void {
    User::factory()->create(['phone' => '+27821234567']);
    app()->detectEnvironment(fn () => 'production');
    $this->withoutMiddleware(PreventRequestForgery::class);
    $this->post('/sign-in/phone', ['phone' => '0821234567'])->assertSessionHasErrors(['phone' => 'farmer.signin.no-sms'])->assertSessionMissing('demo-code');
    expect(SendCode::canSend())->toBeFalse();
});

it('asks for the second step after the password and after a phone code', function (): void {
    $secret = app(SecondStep::class)->newSecret();
    $person = User::factory()->create(['email' => 'rethabile@example.com', 'phone' => '+27821234567']);
    $spare = app(SecondStep::class)->turnOn($person, $secret);

    $code = $this->post('/sign-in/phone', ['phone' => '0821234567'])->getSession()->get('demo-code');
    $this->post('/sign-in/code', ['code' => $code])->assertRedirect('/sign-in/second');
    $this->assertGuest();
    $this->post('/sign-in/second', ['code' => '000000'])->assertSessionHasErrors('code');
    $now = (new Google2FA)->getCurrentOtp($secret);
    $this->post('/sign-in/second', ['code' => $now])->assertRedirect('/home');
    $this->post('/sign-out');

    // The same numbers a second time do not work. A spare code does, once.
    $this->post('/sign-in', ['email' => 'rethabile@example.com', 'password' => 'a-long-test-password'])->assertRedirect('/sign-in/second');
    $this->post('/sign-in/second', ['code' => $now])->assertSessionHasErrors('code');
    $this->post('/sign-in/second', ['code' => strtoupper($spare[0])])->assertRedirect('/home');
    expect($person->fresh()->second_step_spare)->toHaveCount(7)
        ->and(HistoryEntry::where('action', 'second-step.spare-used')->count())->toBe(1);
});

it('cannot jump over a step', function (): void {
    foreach (['/sign-in/code', '/sign-in/who', '/sign-in/second'] as $address) {
        $this->get($address)->assertRedirect('/sign-in');
    }
    $this->post('/sign-in/second', ['code' => '123456'])->assertRedirect('/sign-in');
    $this->post('/sign-in/who', ['id' => owner()->id])->assertRedirect('/sign-in');
    $this->assertGuest();
});

it('makes sensitive roles set up the second step, and leaves the others alone', function (): void {
    config(['tshala.second_step' => true]);
    $this->actingAs(person('finance-manager'))->get('/home')->assertRedirect('/second-step');
    $this->get('/second-step')->assertOk();
    $this->actingAs(person('farmer', places()['ward']))->get('/home')->assertOk();
    $this->actingAs(owner())->get('/hq')->assertRedirect('/second-step');
});

it('turns the second step on only with the right numbers', function (): void {
    $this->actingAs(person('finance-manager'));
    $secret = str_replace(' ', '', $this->get('/second-step')->viewData('page')['props']['secret']);
    $this->post('/second-step', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->post('/second-step', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertSessionHas('spare-codes');
    expect(auth()->user()->fresh()->second_step_at)->not->toBeNull();
    $raw = DB::table('users')->where('id', auth()->id())->first();
    expect($raw->second_step_secret)->not->toContain($secret);
});

it('lets an invited person choose a password, once', function (): void {
    $this->actingAs(person('programme-administrator', null, 'Sibusiso'))->post('/hq/people', [
        'name' => 'Ayanda', 'email' => 'Ayanda@Example.com', 'role' => 'national-executive', 'area' => Area::nation()->id,
    ])->assertSessionHasNoErrors();
    $link = parse_url(session('invite'), PHP_URL_PATH);
    auth()->logout();

    $this->get($link)->assertOk();
    $this->post($link, ['password' => 'short'])->assertSessionHasErrors('password');
    $this->post($link, ['password' => 'four easy words here'])->assertRedirect('/sign-in?with=email');
    $this->post($link, ['password' => 'somebody else tries'])->assertRedirect($link);
    $this->post('/sign-in', ['email' => 'ayanda@example.com', 'password' => 'four easy words here'])->assertRedirect('/home');
});

it('signs out the other phones and keeps this one', function (): void {
    $me = person('trainer', places()['ward']);
    $this->actingAs($me)->post('/me/sign-out-elsewhere');
    $this->get('/me')->assertOk();

    $this->withSession(['signed_in_at' => now()->subHour()->getTimestamp()])->get('/me')->assertRedirect('/sign-in');
});
