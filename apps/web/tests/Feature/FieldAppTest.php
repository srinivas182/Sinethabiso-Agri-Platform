<?php

use App\Platform\History\HistoryEntry;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\People;
use App\Platform\SignIn\SecondStep;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Farmers\Consent;
use Modules\Farmers\Farmer;
use Modules\Farmers\Farmers;
use Modules\Farmers\Purpose;
use Modules\FieldApp\Device;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function (): void {
    Storage::fake();
    app(ModuleManager::class)->switch('field-app', true);
    $this->at = places();
    $this->sipho = person('field-officer', $this->at['ward'], 'Sipho');
    $this->sipho->update(['phone' => '+27820000002']);
});

function signInPhone(string $phone = '0820000002'): string
{
    $code = test()->postJson('/api/v1/sign-in/phone', ['phone' => $phone])->assertOk()->json('demoCode');

    return test()->postJson('/api/v1/sign-in/code', ['phone' => $phone, 'code' => $code, 'device' => 'Sipho, Galaxy A05'])->assertOk()->json('token');
}

/** @param array<string, mixed> $data */
function piece(string $kind, array $data, ?string $id = null, ?string $at = null): array
{
    return ['id' => $id ?? (string) Str::uuid7(), 'kind' => $kind, 'at' => $at ?? now()->subHour()->toIso8601String(), 'data' => $data];
}

/** @param array<string, mixed> ...$items */
function sendWork(string $token, array ...$items): array
{
    return test()->withToken($token)->postJson('/api/v1/sync', ['items' => $items])->assertOk()->json('results');
}

function newFarmer(array $more = []): array
{
    return ['id' => (string) Str::uuid7(), 'name' => 'Thandi', 'area' => test()->at['ward']->id, 'farms' => ['eggs'], 'language' => 'zu',
        'answers' => ['photo' => ['answer' => true, 'words' => 'Singasigcina yini isithombe sakho?', 'at' => now()->subHours(2)->toIso8601String()]], ...$more];
}

it('signs a phone in with a code, and keeps only a hash of its key', function (): void {
    $token = signInPhone();
    expect(Device::sole())->name->toBe('Sipho, Galaxy A05')->token_hash->not->toBe($token);
    $this->withToken($token)->getJson('/api/v1/sync')->assertOk()->assertJsonPath('me.name', 'Sipho')->assertJsonPath('wards.0.name', 'Ward 12')->assertJsonCount(1, 'wards');
    $this->withToken('wrong')->getJson('/api/v1/sync')->assertUnauthorized()->assertJsonPath('erase', false);
    $this->withToken($token)->postJson('/api/v1/sign-out')->assertOk();
    $this->withToken($token)->getJson('/api/v1/sync')->assertUnauthorized();
});

it('does not let farmers and strangers into the field app', function (): void {
    person('farmer', $this->at['ward'])->update(['phone' => '+27821111111']);
    $code = $this->postJson('/api/v1/sign-in/phone', ['phone' => '0821111111'])->json('demoCode');
    $this->postJson('/api/v1/sign-in/code', ['phone' => '0821111111', 'code' => $code])->assertJsonValidationErrors('code');
    $this->postJson('/api/v1/sign-in/phone', ['phone' => '0829999999'])->assertOk()->assertJsonPath('demoCode', null);
});

it('asks a manager for the second step on the phone too', function (): void {
    $secret = app(SecondStep::class)->newSecret();
    $naledi = person('ward-manager', $this->at['ward'], 'Naledi');
    $naledi->update(['phone' => '+27820000004']);
    app(SecondStep::class)->turnOn($naledi, $secret);

    $code = $this->postJson('/api/v1/sign-in/phone', ['phone' => '0820000004'])->json('demoCode');
    $ticket = $this->postJson('/api/v1/sign-in/code', ['phone' => '0820000004', 'code' => $code])->assertJsonPath('step', 'second')->assertJsonMissingPath('token')->json('ticket');
    $this->postJson('/api/v1/sign-in/second', ['ticket' => 'guess', 'code' => '000000'])->assertJsonValidationErrors('ticket');
    $this->postJson('/api/v1/sign-in/second', ['ticket' => $ticket, 'code' => '000000'])->assertJsonValidationErrors('code');
    $this->postJson('/api/v1/sign-in/second', ['ticket' => $ticket, 'code' => (new Google2FA)->getCurrentOtp($secret)])->assertJsonPath('step', 'done');
});

it('takes the same work twice and does it once', function (): void {
    $token = signInPhone();
    $work = piece('farmer.add', newFarmer());
    [$first] = sendWork($token, $work);
    [$second] = sendWork($token, $work);

    expect($first['status'])->toBe('done')->and($second)->toEqual($first)
        ->and(Farmer::count())->toBe(1)->and(Consent::count())->toBe(1);
    $thandi = Farmer::sole();
    expect($thandi->id)->toBe($work['data']['id'])
        ->and(Consent::sole()->words)->toBe('Singasigcina yini isithombe sakho?')
        ->and(Consent::sole()->answered_at->diffInMinutes(now()))->toBeGreaterThan(100);
});

it('refuses work with a reason that a person understands, and goes on with the rest', function (): void {
    app(Farmers::class)->add($this->sipho, $this->at['ward'], ['name' => 'Nomsa', 'id_number' => '8001015009087']);
    $results = sendWork(signInPhone(),
        piece('farmer.add', newFarmer(['id_number' => '8001015009087'])),
        piece('farmer.add', newFarmer(['area' => $this->at['farWard']->id])),
        piece('farmer.fly', []),
        piece('farmer.add', newFarmer(['name' => 'Zanele'])),
    );
    expect(array_column($results, 'status'))->toBe(['refused', 'refused', 'refused', 'done'])
        ->and($results[0]['message'])->toBe('The ID number belongs to Nomsa in Ward 12.')
        ->and($results[1]['message'])->toBe('You do not work in this ward any more.');
});

it('merges changes of two people to different things, and asks when it is the same thing', function (): void {
    $thandi = app(Farmers::class)->add($this->sipho, $this->at['ward'], ['name' => 'Thandi', 'adults' => 2, 'children' => 1]);
    $token = signInPhone();
    $thandi->update(['adults' => 3]);

    [$other] = sendWork($token, piece('farmer.change', ['farmer' => $thandi->id, 'was' => ['children' => 1], 'now' => ['children' => 2]]));
    [$same] = sendWork($token, piece('farmer.change', ['farmer' => $thandi->id, 'was' => ['adults' => 2], 'now' => ['adults' => 4]]));
    expect($other['status'])->toBe('done')->and($same)->toMatchArray(['status' => 'conflict', 'here' => ['adults' => 3]]);

    [$chosen] = sendWork($token, piece('farmer.change', ['farmer' => $thandi->id, 'was' => ['adults' => 3], 'now' => ['adults' => 4]]));
    expect($chosen['status'])->toBe('done')->and($thandi->fresh())->adults->toBe(4)->children->toBe(2);
});

it('lets the newest answer of the farmer count, not the one that arrives last', function (): void {
    $thandi = app(Farmers::class)->add($this->sipho, $this->at['ward'], ['name' => 'Thandi'], ['messages' => false]);
    [$late] = sendWork(signInPhone(), piece('farmer.answer', ['farmer' => $thandi->id, 'purpose' => 'messages', 'answer' => true, 'words' => 'May we?'], at: now()->subDay()->toIso8601String()));
    expect($late['status'])->toBe('done')->and($thandi->fresh()->said(Purpose::Messages))->toBeFalse();
});

it('never touches a farmer of another ward', function (): void {
    $far = app(Farmers::class)->add($this->sipho, $this->at['farWard'], ['name' => 'Far']);
    $token = signInPhone();
    [$change, $answer] = sendWork($token, piece('farmer.change', ['farmer' => $far->id, 'now' => ['name' => 'X']]), piece('farmer.answer', ['farmer' => $far->id, 'purpose' => 'photo', 'answer' => true, 'words' => 'x']));
    expect([$change['status'], $answer['status']])->toBe(['refused', 'refused']);
    expect($this->withToken($token)->getJson('/api/v1/sync')->json('farmers'))->toBe([]);
});

it('brings everything once, then only what changed, and says who is gone', function (): void {
    $add = fn (string $name) => app(Farmers::class)->add($this->sipho, $this->at['ward'], ['name' => $name, 'id_number' => $name === 'A' ? '8001015009087' : null]);
    [$a, $b] = [$add('A'), $add('B')];
    $token = signInPhone();
    $first = $this->withToken($token)->getJson('/api/v1/sync')->assertJsonCount(2, 'farmers')->assertJsonPath('more', false)->assertDontSee('8001015009087');
    expect($first->json('packs.en.texts')['farmer.yes'])->toBe('Yes');

    $this->travel(10)->minutes();
    $since = urlencode($this->withToken($token)->getJson('/api/v1/sync')->json('since'));
    $this->withToken($token)->getJson("/api/v1/sync?since={$since}")->assertJsonCount(0, 'farmers');
    app(Farmers::class)->leave($b, true, 'Moved');
    $a->update(['name' => 'AA']);
    $farmers = collect($this->withToken($token)->getJson("/api/v1/sync?since={$since}")->json('farmers'))->keyBy('id');
    expect($farmers[$b->id])->toBe(['id' => $b->id, 'gone' => true])->and($farmers[$a->id]['name'])->toBe('AA');
});

it('brings many farmers in pages without losing one', function (): void {
    foreach (range(1, 1100) as $n) {
        $rows[] = ['id' => Str::uuid7(), 'number' => "X{$n}", 'area_id' => $this->at['ward']->id, 'area_path' => $this->at['ward']->path, 'name' => "F{$n}", 'created_at' => now()->subHour(), 'updated_at' => now()->subHour()];
    }
    DB::table('farmers')->insert($rows);
    $token = signInPhone();
    [$all, $since, $rounds] = [[], '', 0];
    do {
        $page = $this->withToken($token)->getJson('/api/v1/sync?since='.urlencode($since))->json();
        $all = [...$all, ...array_column($page['farmers'], 'id')];
        $since = $page['since'];
    } while ($page['more'] && ++$rounds < 9);
    expect(array_unique($all))->toHaveCount(1100);
});

it('takes a photo later, once, and only after a yes', function (): void {
    $token = signInPhone();
    $yes = newFarmer();
    $no = newFarmer(['answers' => []]);
    sendWork($token, piece('farmer.add', $yes), piece('farmer.add', $no));
    $photo = fn (string $farmer, string $id) => $this->withToken($token)->postJson('/api/v1/photos', ['id' => $id, 'farmer' => $farmer, 'image' => base64_encode(UploadedFile::fake()->image('me.jpg', 900, 900)->getContent())]);
    $id = (string) Str::uuid7();

    $photo($yes['id'], $id)->assertJsonPath('status', 'done');
    $photo($yes['id'], $id)->assertJsonPath('status', 'done');
    $photo($no['id'], (string) Str::uuid7())->assertJsonPath('status', 'refused');
    expect(Storage::allFiles('farmers'))->toHaveCount(1);
    $this->withToken($token)->postJson('/api/v1/photos', ['id' => (string) Str::uuid7(), 'farmer' => $yes['id'], 'image' => 'no picture'])->assertJsonPath('status', 'refused');
});

it('tells a lost phone, a blocked person and a signed-out person to erase everything', function (Closure $close): void {
    $token = signInPhone();
    $this->withToken($token)->getJson('/api/v1/sync')->assertOk();
    $this->travel(1)->minutes();
    $close($this);
    $this->withToken($token)->getJson('/api/v1/sync')->assertUnauthorized()->assertJsonPath('erase', true);
    $this->withToken($token)->postJson('/api/v1/sync', ['items' => [piece('farmer.add', newFarmer())]])->assertUnauthorized();
    expect(Farmer::count())->toBe(0);
})->with([
    'lost' => [fn ($test) => $test->actingAs($test->sipho)->post("/people/{$test->sipho->id}/phones/".Device::sole()->id.'/erase')->assertSessionHasNoErrors()],
    'blocked' => [fn ($test) => app(People::class)->block($test->sipho, 'Left')],
    'signed out elsewhere' => [fn ($test) => $test->actingAs($test->sipho)->post('/me/sign-out-elsewhere')],
]);

it('lets only the person and the manager close a phone', function (): void {
    signInPhone();
    $address = "/people/{$this->sipho->id}/phones/".Device::sole()->id.'/erase';
    $this->actingAs(person('field-officer', $this->at['ward'], 'Other'))->post($address)->assertForbidden();
    $this->actingAs(person('ward-manager', $this->at['ward'], 'Naledi'))->post($address)->assertSessionHasNoErrors();
    expect(HistoryEntry::where('action', 'device.erase')->count())->toBe(1);
});

it('closes the door when the module is off', function (): void {
    $token = signInPhone();
    app(ModuleManager::class)->switch('field-app', false);
    $this->withToken($token)->getJson('/api/v1/sync')->assertNotFound();
});
