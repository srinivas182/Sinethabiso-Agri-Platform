<?php

use App\Models\User;
use App\Platform\Brand\Brand;
use App\Platform\Care\Care;
use App\Platform\History\HistoryEntry;
use App\Platform\Mail\Mail;
use App\Platform\Modules\ModuleException;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use App\Platform\Privacy\PersonData;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Farmers\Farmer;
use Modules\Farmers\Farmers;
use Modules\Farmers\Forgotten;
use Modules\PlatformHq\Customer;
use Modules\PlatformHq\Customers;
use Modules\PlatformHq\Install;
use Modules\PlatformHq\Release;
use Modules\PlatformHq\Releases;
use Modules\PlatformHq\Signature;
use Modules\PlatformHq\Wrong;

/** @return array{pair: string, pem: string} */
function signer(): array
{
    $pair = sodium_crypto_sign_keypair();

    return ['pair' => $pair, 'pem' => "-----BEGIN PUBLIC KEY-----\n".base64_encode(hex2bin('302a300506032b6570032100').sodium_crypto_sign_publickey($pair))."\n-----END PUBLIC KEY-----\n"];
}

/** @param array<string, mixed> $more */
function bundle(string $version, string $pair, array $more = [], string $id = 'asha'): string
{
    $files = $more['bytes'] ?? ['compose.yml' => 'services', 'tshala' => '#!/bin/sh'];
    unset($more['bytes']);
    $text = (string) json_encode([...['format' => 1, 'version' => $version, 'number' => Care::number($version), 'build' => 'b', 'image' => 'ghcr.io/x/tshala@sha256:'.str_repeat('a', 64), 'from' => 0, 'ends' => today()->addDays(60)->toDateString(), 'urgent' => false, 'files' => array_map(fn (string $one): string => hash('sha256', $one), $files), 'notes' => ['New']], ...$more]);

    return (string) json_encode(['manifest' => base64_encode($text), 'signatures' => [$id => base64_encode(sodium_crypto_sign_detached($text, sodium_crypto_sign_secretkey($pair)))], 'files' => array_map(base64_encode(...), $files)]);
}

/** @param array<string, mixed> $more @return array<string, mixed> */
function helloFacts(string $version, array $more = []): array
{
    return [...['version' => $version, 'number' => Care::number($version), 'build' => 'b', 'go' => 'window', 'hold' => null, 'modules' => ['farmers'], 'checks' => [['key' => 'database', 'ok' => true]], 'backup' => ['at' => now()->subHour()->toIso8601String(), 'mb' => 12, 'elsewhere' => true], 'practice' => null, 'free_gb' => 40, 'last' => null], ...$more];
}

function hqOn(): void
{
    app(ModuleManager::class)->switch('platform-hq', true);
}

/** A customer whose server has its key already. @return array{Customer, string} */
function served(string $name, string $channel = 'all'): array
{
    [$customer, $code] = app(Customers::class)->add(['name' => $name, 'address' => Str::slug($name).'.example.com', 'country' => 'South Africa', 'contact' => null, 'channel' => $channel]);

    return [$customer, (string) app(Customers::class)->begin($code)];
}

it('keeps our own team and farmers in two installations', function (): void {
    $modules = app(ModuleManager::class);
    hqOn();
    expect(fn () => $modules->switch('farmers', true))->toThrow(ModuleException::class, 'A customer gets an installation of its own');
    $modules->switch('platform-hq', false);
    $modules->switch('farmers', true);
    expect(fn () => $modules->switch('platform-hq', true))->toThrow(ModuleException::class, 'needs an installation of its own');
    $this->actingAs(owner())->put('/hq/modules/platform-hq', ['on' => true])->assertSessionHasErrors('module');
    $this->get('/hq/customers')->assertNotFound();
});

it('reads a public key like openssl does', function (): void {
    $folder = sys_get_temp_dir().'/sign-'.Str::random(6);
    mkdir($folder);
    file_put_contents("{$folder}/text", 'one version');
    Process::path($folder)->run('openssl genpkey -algorithm ed25519 -out k.key && openssl pkey -in k.key -pubout -out k.pem && openssl pkeyutl -sign -inkey k.key -rawin -in text -out sig')->throw();
    $pem = (string) file_get_contents("{$folder}/k.pem");
    expect(Signature::fits((string) file_get_contents("{$folder}/sig"), 'one version', $pem))->toBeTrue()
        ->and(Signature::fits((string) file_get_contents("{$folder}/sig"), 'two version', $pem))->toBeFalse()
        ->and(Signature::key('-----BEGIN PRIVATE KEY-----'))->toBeNull();
    Process::run(['rm', '-r', $folder]);
});

it('takes only a release that somebody we know signed, and nobody changed', function (): void {
    hqOn();
    ['pair' => $pair, 'pem' => $pem] = signer();
    $releases = app(Releases::class);
    expect(fn () => $releases->add(bundle('1.0.0', $pair), 'Asha'))->toThrow(Wrong::class, 'Nobody we know');
    $releases->addKey('asha', 'Asha', $pem);
    $changed = json_decode(bundle('1.0.0', $pair), true);
    $changed['files']['tshala'] = base64_encode('rm -rf /');
    $other = json_decode(bundle('1.0.0', $pair), true);
    $other['manifest'] = base64_encode(str_replace('1.0.0', '1.0.1', (string) base64_decode($other['manifest'])));
    expect(fn () => $releases->add((string) json_encode($changed), 'Asha'))->toThrow(Wrong::class, 'not the one that was signed')
        ->and(fn () => $releases->add((string) json_encode($other), 'Asha'))->toThrow(Wrong::class, 'Nobody we know')
        ->and(fn () => $releases->add(bundle('1.0.0', signer()['pair']), 'Asha'))->toThrow(Wrong::class, 'Nobody we know')
        ->and(fn () => $releases->add(bundle('1.0.0', $pair, ['image' => 'ghcr.io/x/tshala:latest']), 'Asha'))->toThrow(Wrong::class, 'no print')
        ->and(fn () => $releases->add(bundle('1.0.0', $pair, ['bytes' => ['compose.yml' => 'a', 'tshala' => 'b', '../etc/passwd' => 'c']]), 'Asha'))->toThrow(Wrong::class, 'not the one')
        ->and(fn () => $releases->add(bundle('1.0.0', $pair, ['ends' => '2020-01-01']), 'Asha'))->toThrow(Wrong::class, 'too old');

    $file = fn (string $text): UploadedFile => UploadedFile::fake()->createWithContent('release.json', $text);
    $asha = owner();
    $this->actingAs($asha)->post('/hq/releases', ['file' => $file(bundle('1.0.0', $pair))])->assertSessionHasNoErrors();
    $this->actingAs($asha)->post('/hq/releases', ['file' => $file(bundle('1.0.0', $pair))])->assertSessionHasErrors();
    $this->actingAs($asha)->get('/hq/releases')->assertInertia(fn (Page $page) => $page->component('platform/Releases')->where('releases.0.stage', 'ready')->where('releases.0.signed', ['Asha']));
    expect(fn () => $releases->dropKey('asha'))->toThrow(Wrong::class, 'last key');
});

it('gives a release to the test platform first, then to a few, then to everybody', function (): void {
    hqOn();
    ['pair' => $pair, 'pem' => $pem] = signer();
    $releases = app(Releases::class);
    $releases->addKey('asha', 'Asha', $pem);
    [, $test] = served('Test', 'test');
    [, $few] = served('Early', 'few');
    [, $all] = served('Late');
    $release = $releases->add(bundle('1.1.0', $pair), 'Asha');
    $ask = fn (string $token, string $version = '1.0.0', array $more = []) => $this->withToken($token)->postJson('/api/v1/care/hello', helloFacts($version, $more))->assertOk()->json('release.number');
    expect($ask($test))->toBeNull();
    $releases->step($release);
    expect($ask($test))->toBe(1_001_000)->and($ask($few))->toBeNull()->and($ask($all))->toBeNull();
    expect(fn () => $releases->step($release))->toThrow(Wrong::class, 'Nobody has it yet');
    $ask($test, '1.1.0');
    expect(fn () => $releases->step($release))->toThrow(Wrong::class, 'one day');
    $this->travel(25)->hours();
    $ask($test, '1.1.0');
    $releases->step($release);
    expect($ask($few))->toBe(1_001_000)->and($ask($all))->toBeNull();
    // It did not work there, so nobody else gets it.
    $ask($few, '1.0.0', ['last' => ['number' => 1_001_000, 'result' => 'back', 'why' => 'answer', 'at' => now()->toIso8601String()]]);
    $this->travel(25)->hours();
    expect(fn () => $releases->step($release))->toThrow(Wrong::class, 'went back')->and(Install::sole()->why)->toBe('answer')
        ->and(Customer::where('name', 'Early')->value('state'))->toBe('bad');
    $releases->stop($release);
    expect($ask($few))->toBeNull();

    // Somebody far behind needs the step in between.
    $releases->add(bundle('1.2.0', $pair), 'Asha')->update(['stage' => 'all']);
    $releases->add(bundle('2.0.0', $pair, ['from' => 1_002_000]), 'Asha')->update(['stage' => 'all']);
    expect($ask($all))->toBe(1_002_000)->and($ask($all, '1.2.0'))->toBe(2_000_000)->and($ask($all, '2.0.0'))->toBeNull();
});

it('hands out the files of the own release only, and only to who has a key', function (): void {
    hqOn();
    ['pair' => $pair, 'pem' => $pem] = signer();
    app(Releases::class)->addKey('asha', 'Asha', $pem);
    app(Releases::class)->add(bundle('1.1.0', $pair), 'Asha')->update(['stage' => 'all']);
    [$customer, $token] = served('Late');
    $this->withToken($token)->get('/api/v1/care/releases/1001000/compose.yml')->assertOk()->assertContent('services');
    $this->withToken($token)->get('/api/v1/care/releases/1001000/.env')->assertNotFound();
    $this->withToken('tsc_wrong')->getJson('/api/v1/care/releases/1001000/compose.yml')->assertUnauthorized();
    app(Customers::class)->stop($customer);
    $this->withToken($token)->postJson('/api/v1/care/hello', helloFacts('1.0.0'))->assertUnauthorized();
});

it('does not want to know more than it asks', function (): void {
    hqOn();
    [, $token] = served('Late');
    $say = fn (array $more) => $this->withToken($token)->postJson('/api/v1/care/hello', helloFacts('1.0.0', $more));
    $say(['farmers' => 1200])->assertStatus(422)->assertJsonPath('message', 'We do not want to know: farmers');
    $say(['practice' => ['at' => now()->toIso8601String(), 'ok' => true, 'seconds' => 3, 'proof' => ['farmers' => 3]]])->assertStatus(422);
    $say(['last' => ['number' => 1, 'result' => 'back', 'why' => 'Thandi said so', 'at' => now()->toIso8601String()]])->assertStatus(422);
    $say([])->assertOk();
    expect(json_encode(app(Care::class)->facts()))->not->toContain('name')
        ->and(array_keys(app(Care::class)->facts()))->toBe(['version', 'number', 'build', 'modules', 'checks', 'go', 'hold']);
});

it('makes one line for a new server, that works one time', function (): void {
    hqOn();
    ['pem' => $pem] = signer();
    app(Releases::class)->addKey('asha', 'Asha', $pem);
    $asha = owner();
    $new = ['name' => "Mama's Farms", 'address' => 'Farm.Example.com', 'country' => 'South Africa', 'contact' => '', 'channel' => 'all'];
    $this->actingAs($asha)->post('/hq/customers', [...$new, 'address' => 'farm'])->assertSessionHasErrors('address');
    $this->actingAs($asha)->post('/hq/customers', [...$new, 'name' => 'A $(rm) "x"'])->assertSessionHasErrors('name');
    $this->actingAs($asha)->post('/hq/customers', $new)->assertSessionHasNoErrors();
    $customer = Customer::sole();
    $code = session('code');
    $this->get("/hq/customers/{$customer->id}")->assertInertia(fn (Page $page) => $page->where('command', fn (string $line): bool => str_contains($line, "/install/{$code}")));
    $this->get("/hq/customers/{$customer->id}")->assertInertia(fn (Page $page) => $page->where('command', null));
    auth()->logout();
    $script = (string) $this->get("/install/{$code}")->assertOk()->getContent();
    expect($script)->toContain("ADDRESS='farm.example.com'")->toContain('BEGIN PUBLIC KEY')->toContain("CUSTOMER='Mama'\\''s Farms'")->not->toContain('#@');
    $file = tempnam(sys_get_temp_dir(), 'install');
    file_put_contents($file, $script);
    expect(Process::run(['bash', '-n', $file])->successful())->toBeTrue();
    unlink($file);
    $token = $this->postJson('/api/v1/care/begin', ['code' => $code])->assertOk()->json('token');
    $this->postJson('/api/v1/care/begin', ['code' => $code])->assertStatus(410);
    $this->get("/install/{$code}")->assertStatus(410);
    expect($customer->fresh()->token_hash)->toBe(hash('sha256', $token));
    $this->actingAs(User::factory()->create())->get('/hq/customers')->assertForbidden();
});

it('says who needs us, and writes one letter', function (): void {
    hqOn();
    [$good, $a] = served('Good');
    [$old, $b] = served('Old backup');
    $this->withToken($a)->postJson('/api/v1/care/hello', helloFacts('1.0.0'))->assertOk();
    $this->withToken($b)->postJson('/api/v1/care/hello', helloFacts('1.0.0', ['backup' => ['at' => now()->subDays(3)->toIso8601String(), 'mb' => 5, 'elsewhere' => true], 'free_gb' => 2]))->assertOk();
    expect($good->fresh()->state)->toBe('good')->and($old->fresh()->trouble)->toBe(['The last backup is 3 days old.', 'Only 2 GB are free.']);
    owner();
    $mail = Mockery::mock(Mail::class);
    $mail->shouldReceive('ready')->andReturn(true);
    $mail->shouldReceive('send')->twice();
    $this->travel(2)->hours();
    expect(app(Customers::class)->watch($mail, app(Brand::class)))->toBe(2)
        ->and(app(Customers::class)->watch($mail, app(Brand::class)))->toBe(0)
        ->and($good->fresh()->state)->toBe('quiet');
    // It calls again, and is good again. The next trouble is a new letter.
    $this->withToken($a)->postJson('/api/v1/care/hello', helloFacts('1.0.0'))->assertOk();
    expect($good->fresh()->told_at)->toBeNull()->and($good->fresh()->state)->toBe('good');
    $this->travel(2)->hours();
    expect(app(Customers::class)->watch($mail, app(Brand::class)))->toBe(1);
});

it('lets the customer choose when an update comes', function (): void {
    $asha = owner();
    $care = app(Care::class);
    $this->travelTo(now()->timezone('Africa/Johannesburg')->setTime(13, 0));
    expect($care->go())->toBe('later');
    $want = fn (array $data) => $this->actingAs($asha)->post('/hq/care', $data);
    $want(['what' => 'hour', 'hour' => 12])->assertSessionHasNoErrors();
    expect(app(Care::class)->go())->toBe('window');
    $want(['what' => 'hour', 'hour' => 23]);
    expect(app(Care::class)->go())->toBe('later');
    $want(['what' => 'hold', 'days' => 30])->assertSessionHasErrors('days');
    $want(['what' => 'hold', 'days' => 7]);
    expect(app(Care::class)->go())->toBe('hold');
    $want(['what' => 'now']);
    expect(app(Care::class)->go())->toBe('now');
    // The caretaker tried, so the wish is done.
    app(Care::class)->note(['last' => ['number' => 5, 'result' => 'done', 'at' => now()->toIso8601String()], 'evil' => 'x']);
    expect(app(Care::class)->wish()['now'])->toBeFalse()->and(app(Care::class)->noted())->not->toHaveKey('evil');
    $this->get('/hq/care')->assertInertia(fn (Page $page) => $page->component('hq/Care')->where('note.last.result', 'done'));
    $this->actingAs(User::factory()->create())->get('/hq/care')->assertForbidden();
});

it('forgets again who was forgotten, when an old backup comes back', function (): void {
    $officer = owner();
    $ward = Area::nation()->addBelow('P')->addBelow('R')->addBelow('W');
    $farmer = app(Farmers::class)->add($officer, $ward, ['name' => 'Nomsa Dlamini', 'phone' => '+27829990001', 'farms' => ['eggs'], 'face' => 1, 'adults' => 1, 'children' => 0], []);
    $stays = app(Farmers::class)->add($officer, $ward, ['name' => 'Jabu Ndlovu', 'phone' => null, 'farms' => ['eggs'], 'face' => 1, 'adults' => 1, 'children' => 0], []);
    DB::beginTransaction();
    app(PersonData::class)->erase($farmer->id);
    Artisan::call('tshala:forgotten');
    $list = trim(Artisan::output());
    expect($list)->toBe($farmer->id);
    DB::rollBack(); // the old backup, where Nomsa is still there
    expect(Farmer::find($farmer->id)->name)->toBe('Nomsa Dlamini');
    expect(app(Forgotten::class)->again(["{$list}\n", 'no id', $list]))->toBe(1);
    expect(Farmer::find($farmer->id)->name)->toBe(Farmer::FORGOTTEN)->and(Farmer::find($farmer->id)->phone)->toBeNull()->and(Farmer::find($stays->id)->name)->toBe('Jabu Ndlovu')
        ->and(HistoryEntry::where('action', 'privacy.again')->sole()->subject_name)->toBe('1');
});

it('says if a database from a backup is whole', function (): void {
    expect(Artisan::call('tshala:proof'))->toBe(0);
    $proof = json_decode(trim(Artisan::output()), true);
    expect($proof['ok'])->toBeTrue()->and($proof['tables'])->toBeGreaterThan(50);
});

it('only adds tables and columns in an update, so that the version before still works', function (): void {
    // Everything up to sprint 21 was never with a customer. From here on, taking away comes one release later.
    $files = array_filter([...glob(base_path('database/migrations/*.php')) ?: [], ...glob(base_path('modules/*/migrations/*.php')) ?: []], fn (string $one): bool => basename($one) >= '2027_04_10');
    expect($files)->not->toBeEmpty();
    foreach ($files as $file) {
        $up = Str::before(Str::after((string) file_get_contents($file), 'function up()'), 'function down()');
        expect(preg_match('/dropColumn|dropIfExists|Schema::drop|renameColumn|Schema::rename|DROP (TABLE|COLUMN)|RENAME|TRUNCATE/i', $up))->toBe(0, basename($file).' takes something away. Do it one release later, and write why.');
    }
});
