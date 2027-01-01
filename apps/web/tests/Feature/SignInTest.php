<?php

use App\Models\User;
use App\Platform\History\HistoryEntry;
use Illuminate\Support\Facades\RateLimiter;

it('signs the owner in and writes it down', function () {
    owner()->forceFill(['email' => 'asha@example.com'])->save();

    $this->post('/sign-in', ['email' => 'Asha@Example.com', 'password' => 'a-long-test-password'])->assertRedirect('/hq');

    $this->assertAuthenticated();
    expect(HistoryEntry::sole()->action)->toBe('person.signed-in');
});

it('gives the same answer for a wrong password and an unknown person', function () {
    owner()->forceFill(['email' => 'asha@example.com'])->save();

    foreach (['asha@example.com', 'nobody@example.com'] as $email) {
        $this->post('/sign-in', ['email' => $email, 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => 'The email or the password is not right.']);
    }
    $this->assertGuest();
});

it('closes the door for a while after five wrong tries', function () {
    owner()->forceFill(['email' => 'asha@example.com'])->save();
    foreach (range(1, 5) as $try) {
        $this->post('/sign-in', ['email' => 'asha@example.com', 'password' => 'wrong']);
    }

    $this->post('/sign-in', ['email' => 'asha@example.com', 'password' => 'a-long-test-password'])->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->travel(6)->minutes();
    $this->post('/sign-in', ['email' => 'asha@example.com', 'password' => 'a-long-test-password'])->assertRedirect('/hq');
});

it('signs out', function () {
    $this->actingAs(owner())->post('/sign-out')->assertRedirect('/sign-in');
    $this->assertGuest();
});

it('cannot make somebody an owner from a form', function () {
    expect(fn () => (new User)->fill(['name' => 'X', 'is_owner' => true]))->toThrow(Exception::class);
});

it('makes the first owner on the server only, with a long password', function () {
    $ask = 'Password, at least 12 characters';
    $this->artisan('tshala:owner', ['email' => 'a@b.co', 'name' => 'A'])->expectsQuestion($ask, 'short')->assertFailed();
    $this->artisan('tshala:owner', ['email' => 'a@b.co', 'name' => 'A'])->expectsQuestion($ask, 'long enough password')->assertSuccessful();

    expect(User::sole()->is_owner)->toBeTrue();
});

it('does not lock out a whole mobile network that shares one address', function (): void {
    User::factory()->create(['email' => 'naledi@example.com', 'password' => 'a-long-test-password']);
    foreach (range(1, 60) as $n) {
        $this->post('/sign-in', ['email' => "person{$n}@example.com", 'password' => 'wrong'])->assertSessionHasErrors('email');
    }

    $this->post('/sign-in', ['email' => 'naledi@example.com', 'password' => 'a-long-test-password'])->assertRedirect('/hq');
});

it('stops an address that keeps guessing for many people', function (): void {
    foreach (range(1, 300) as $n) {
        RateLimiter::hit('sign-in-address:'.sha1('127.0.0.1'), 300);
    }

    $this->post('/sign-in', ['email' => 'someone@example.com', 'password' => 'wrong'])
        ->assertSessionHasErrors(['email' => 'Too many tries. Wait 5 minutes and try again.']);
});
