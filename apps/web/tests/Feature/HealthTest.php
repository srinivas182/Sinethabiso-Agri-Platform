<?php

use App\Platform\Health\Health;
use App\Platform\Health\WorkerBeat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake());

it('tells everybody only that it works, and the version', function () {
    $this->get('/status')->assertOk()->assertExactJson(['status' => 'ok', 'version' => config('tshala.version'), 'build' => 'local'])
        ->assertCookieMissing(config('session.cookie'));
});

it('leaves the work to other servers when the database is away', function () {
    DB::shouldReceive('scalar')->andThrow(new RuntimeException('password=secret'));

    $this->get('/status')->assertStatus(503)->assertDontSee('secret');
});

it('sees when jobs and the clock stand still', function () {
    $checks = collect(app(Health::class)->checks())->keyBy('key');
    expect($checks['worker']['ok'])->toBeFalse()->and($checks['clock']['todo'])->toBe('Start the scheduler.');

    (new WorkerBeat)->handle();
    Cache::put(Health::SCHEDULER_BEAT, now()->toIso8601String());
    expect(collect(app(Health::class)->checks())->every('ok'))->toBeTrue();

    $this->travel(5)->minutes();
    expect(collect(app(Health::class)->checks())->keyBy('key')['worker']['ok'])->toBeFalse();
});

it('sends the safety headers on every page', function () {
    $response = $this->get('/sign-in')->assertOk();

    expect($response->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

it('shows a kind page instead of an error', function () {
    $this->get('/nowhere')->assertNotFound()->assertInertia(fn ($page) => $page->component('Problem')->where('status', 404));
});
