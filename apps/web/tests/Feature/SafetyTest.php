<?php

use App\Models\User;
use App\Platform\Brand\Brand;
use App\Platform\Health\Health;
use App\Platform\Health\Watch;
use App\Platform\Health\WorkerBeat;
use App\Platform\History\HistoryEntry;
use App\Platform\Languages\Languages;
use App\Platform\Mail\Mail;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use App\Platform\People\Roles;
use App\Platform\Safety\SafetyLetter;
use App\Platform\Settings\Settings;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;
use Modules\AiHelper\Library;

it('ends a session after half a day for who has strong rights, and after a month for a farmer', function (): void {
    $asha = owner();
    $farmer = User::factory()->create(['is_staff' => false]);
    Assignment::create(['user_id' => $farmer->id, 'role' => 'farmer', 'area_id' => Area::nation()->id]);
    $this->travelTo(now()->startOfDay()->addHours(6));

    $this->actingAs($asha)->get('/hq/modules')->assertOk();
    $this->travel(11)->hours();
    $this->get('/hq/modules')->assertOk();
    // All day long in use, and still over.
    $this->travel(2)->hours();
    $this->get('/hq/modules')->assertRedirect('/sign-in');
    $this->assertGuest();

    $this->actingAs($farmer)->get('/home')->assertOk();
    $this->travel(20)->days();
    $this->get('/home')->assertOk();
    $this->travel(11)->days();
    $this->get('/home')->assertRedirect('/sign-in');
});

it('writes to a person who signs in from a new place, but not the first time and not twice', function (): void {
    Queue::fake([SafetyLetter::class]);
    $person = User::factory()->create(['email' => 'naledi@example.com', 'password' => 'a-long-test-password']);
    $in = fn (array $cookies = []) => $this->withCookies($cookies)->post('/sign-in', ['email' => 'naledi@example.com', 'password' => 'a-long-test-password'])->assertRedirect('/home');
    $cookie = $in()->getCookie('been-here')->getValue();
    Queue::assertNothingPushed();
    $this->post('/sign-out');
    $in(['been-here' => $cookie]);
    Queue::assertNothingPushed();
    $this->post('/sign-out');
    $this->app['cookie']->flushQueuedCookies();
    $this->flushSession();
    $in(['been-here' => 'somebody.else']);
    Queue::assertPushed(SafetyLetter::class, 1);
    expect(HistoryEntry::where('action', 'person.new-browser')->where('subject_id', $person->id)->count())->toBe(1);
});

it('notices when somebody tries many passwords, and tells only the person', function (): void {
    Queue::fake([SafetyLetter::class]);
    $person = User::factory()->create(['email' => 'naledi@example.com', 'password' => 'a-long-test-password']);
    foreach (range(1, 24) as $n) {
        // From many addresses, so that the limit of one address does not stop it first.
        $answer = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.$n])->post('/sign-in', ['email' => 'naledi@example.com', 'password' => 'wrong']);
        $nobody = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.$n])->post('/sign-in', ['email' => 'nobody@example.com', 'password' => 'wrong']);
        expect($answer->getStatusCode())->toBe($nobody->getStatusCode())->and($answer->headers->get('Location'))->toBe($nobody->headers->get('Location'));
    }
    Queue::assertPushed(SafetyLetter::class, 1);
    expect(HistoryEntry::where('action', 'person.tries')->sole()->subject_id)->toBe($person->id);
});

it('allows only styles and programs of this page', function (): void {
    $one = (string) $this->get('/sign-in')->headers->get('Content-Security-Policy');
    $two = (string) $this->get('/sign-in')->headers->get('Content-Security-Policy');
    expect($one)->toContain("script-src 'self';")->toContain("object-src 'none'")->not->toContain("style-src 'self' 'unsafe-inline'");
    preg_match("/'nonce-([^']+)'/", $one, $a);
    preg_match("/'nonce-([^']+)'/", $two, $b);
    expect($a[1])->not->toBe($b[1]);
    $this->get('/sign-in')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
});

it('keeps nothing of one person for the next, when the program stays in memory', function (): void {
    // These are made new for each page. Whoever lives longer must ask for them each time, and never keep one.
    $short = [Access::class, Settings::class, Languages::class, Brand::class, Roles::class, ModuleManager::class, Request::class, Guard::class];
    $bindings = app()->getBindings();
    $wrong = [];
    foreach ($bindings as $class => $how) {
        if (! $how['shared'] || in_array($class, $short, true) || ! class_exists($class) || ! preg_match('/^(App|Modules)\\\\/', $class)) {
            continue;
        }
        foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $one) {
            $type = $one->getType();
            if ($type instanceof ReflectionNamedType && in_array($type->getName(), $short, true)) {
                $scoped = (new ReflectionProperty(app(), 'scopedInstances'))->getValue(app());
                if (! in_array($class, $scoped, true)) {
                    $wrong[] = "{$class} keeps {$type->getName()}";
                }
            }
        }
    }
    expect($wrong)->toBe([]);

    // Something in a class and not in an object stays too.
    foreach ([...glob(app_path('*/*/*.php')) ?: [], ...glob(app_path('*/*/*/*.php')) ?: [], ...glob(base_path('modules/*/src/*.php')) ?: []] as $file) {
        if (preg_match('/^\s*(public|protected|private)\s+static\s+(?!function)[^(]*\$\w+/m', (string) file_get_contents($file)) === 1 && ! str_ends_with($file, 'partners/src/Address.php')) {
            $wrong[] = $file;
        }
    }
    expect($wrong)->toBe([]);
});

it('hears at once when a module goes off, also in a worker that runs for hours', function (): void {
    app(ModuleManager::class)->switch('ai-helper', true);
    $library = app(Library::class);
    $before = $library->mark();
    app()->forgetScopedInstances();
    app(ModuleManager::class)->switch('crops', ! app(ModuleManager::class)->isOn('crops'));
    app()->forgetScopedInstances();
    expect(app(Library::class))->toBe($library)->and($library->mark())->not->toBe($before);
});

it('counts faults without what somebody typed, and writes one letter when it stays wrong', function (): void {
    $asha = owner();
    $watch = app(Watch::class);
    $health = app(Health::class);
    Cache::put(Health::SCHEDULER_BEAT, now()->toIso8601String(), 3600);
    (new WorkerBeat)->handle();
    $mail = Mockery::mock(Mail::class);
    $mail->shouldReceive('ready')->andReturn(true);
    $mail->shouldReceive('send')->twice();
    expect($watch->look($health, $mail, app(Brand::class)))->toBeNull();
    foreach (range(1, 12) as $n) {
        $watch->fault(new RuntimeException('Thandi, 082 000 0001'));
    }
    expect(json_encode($watch->places()))->not->toContain('Thandi')->toContain('SafetyTest.php')
        ->and($watch->look($health, $mail, app(Brand::class)))->toBeNull()
        ->and($watch->look($health, $mail, app(Brand::class)))->toContain('Faults needs help')
        ->and($watch->look($health, $mail, app(Brand::class)))->toBeNull();
    $this->actingAs($asha)->get('/hq/health')->assertInertia(fn (Page $page) => $page->where('checks', fn ($all): bool => collect($all)->firstWhere('key', 'faults')['ok'] === false)->has('places.faults', 1));
    $this->travel(3)->hours();
    Cache::put(Health::SCHEDULER_BEAT, now()->toIso8601String(), 3600);
    (new WorkerBeat)->handle();
    expect($watch->look($health, $mail, app(Brand::class)))->toBeNull()
        ->and($watch->look($health, $mail, app(Brand::class)))->toContain('everything works again');
});

it('shows slow pages by their pattern, and never by the number of a farmer', function (): void {
    $watch = app(Watch::class);
    $watch->page('GET /hq/farmers/{farmer}', 3100);
    $watch->page('GET /home', 20);
    expect($watch->places()['slow'])->toBe([['place' => 'GET /hq/farmers/{farmer}', 'n' => 1, 'ms' => 3100]]);
    $this->actingAs(owner())->get('/hq/bad-days')->assertOk();
});
