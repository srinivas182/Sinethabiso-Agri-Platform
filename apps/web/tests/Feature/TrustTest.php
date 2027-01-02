<?php

use App\Models\User;
use App\Platform\History\HistoryEntry;
use App\Platform\Integrations\Catalog;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use App\Platform\Privacy\PersonData;
use App\Platform\Settings\Settings;
use App\Platform\Start\Setup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Farmers\Farmer;
use Modules\Farmers\Farmers;
use Modules\Farmers\FarmersServiceProvider;
use Modules\Funders\Count;
use Modules\Funders\Programme;
use Modules\Privacy\Ask;
use Modules\Privacy\Breach;
use Modules\Privacy\Outside;
use Modules\Privacy\Rights;
use Modules\Support\Call;
use Modules\Support\Look;

beforeEach(function (): void {
    Storage::fake();
    foreach (['farmers', 'privacy', 'support', 'field-app', 'training', 'crops', 'livestock', 'weighing', 'visits', 'dashboards', 'funders', 'messages', 'payments', 'distribution', 'ai-helper'] as $module) {
        if (! app(ModuleManager::class)->isOn($module)) {
            app(ModuleManager::class)->switch($module, true);
        }
    }
    $this->at = places();
    $this->sipho = person('field-officer', $this->at['ward'], 'Sipho');
    $this->nomvula = person('privacy-officer', null, 'Nomvula');
    $this->thandi = app(Farmers::class)->add($this->sipho, $this->at['ward'], ['name' => 'Thandi Nkosi', 'phone' => '+27821234567', 'farms' => ['vegetables'], 'born' => 1980, 'adults' => 2, 'children' => 3], ['photo' => true, 'place' => true]);
    Storage::put('farmers/face.jpg', 'the face');
    $this->thandi->refresh()->update(['photo_path' => 'farmers/face.jpg', 'latitude' => -29.1, 'longitude' => 30.2]);
    $this->user = User::findOrFail($this->thandi->user_id);
});

it('knows every table that holds a farmer', function (): void {
    $known = array_merge(...array_values(array_map(fn (array $one): array => $one['tables'], app(PersonData::class)->parts())));
    $real = array_column(DB::select("SELECT DISTINCT c.table_name FROM information_schema.columns c JOIN pg_class p ON p.relname = c.table_name AND NOT p.relispartition WHERE c.column_name = 'farmer_id' AND c.table_schema = 'public'"), 'table_name');
    // The request itself stays as the proof, and holds no name.
    expect(array_values(array_diff($real, $known, ['privacy_requests'])))->toBe([])->and(array_values(array_diff($known, $real, ['farmers'])))->toBe([]);
});

it('says in a line what each outside service gets', function (): void {
    expect(array_values(array_diff(array_keys(app(Catalog::class)->all()), array_keys(Outside::GETS))))->toBe([]);
});

it('fills sentences and leaves out what is empty', function (): void {
    expect(PersonData::say('{a}[, {b} plants][, on {c}].', ['a' => 'Maize', 'b' => null, 'c' => '5 May']))->toBe('Maize, on 5 May.');
});

it('shows a farmer everything, and gives the file at once', function (): void {
    $this->actingAs($this->user)->get('/my/data')->assertInertia(fn (Page $page) => $page->component('privacy/Mine')->where('paper.parts.0.key', fn (string $key): bool => $key !== '')->has('goes')->has('stays'));
    $file = $this->actingAs($this->user)->post('/my/data/file')->assertOk();
    expect($file->getContent())->toContain('Thandi Nkosi')->toContain('Children at home: 3')->toContain('You said yes to a photo of you')->toContain('inforegulator.org.za');
    expect(Ask::sole())->state->toBe('done')->kind->toBe('see');
});

it('erases after a yes and a week, keeps the proof, and nothing of the person', function (): void {
    $this->actingAs($this->user)->post('/my/data', ['kind' => 'erase'])->assertSessionHasNoErrors();
    $this->actingAs($this->user)->post('/my/data', ['kind' => 'erase']);
    $ask = Ask::sole();
    expect($ask->due_on->toDateString())->toBe(today()->addDays(30)->toDateString());
    $this->actingAs($this->sipho)->get("/hq/privacy/{$ask->id}")->assertNotFound();
    $this->actingAs($this->nomvula)->get("/hq/privacy/{$ask->id}")->assertInertia(fn (Page $page) => $page->where('farmer.name', 'Thandi Nkosi')->where('reasons', []));
    $this->actingAs($this->nomvula)->post("/hq/privacy/{$ask->id}", ['what' => 'erase'])->assertSessionHasNoErrors();
    expect(app(Rights::class)->eraseWhoWaited())->toBe(0)->and($this->thandi->refresh()->name)->toBe('Thandi Nkosi');

    $this->travel(7)->days();
    expect(app(Rights::class)->eraseWhoWaited())->toBe(1);
    $row = (array) DB::table('farmers')->where('id', $this->thandi->id)->first();
    expect($row)->toMatchArray(['name' => Farmer::FORGOTTEN, 'phone' => null, 'id_number' => null, 'born' => null, 'latitude' => null, 'photo_path' => null, 'user_id' => null, 'answers' => '{}'])
        ->and($row['number'])->not->toBe($this->thandi->number)->and(User::find($this->user->id))->toBeNull();
    Storage::assertMissing('farmers/face.jpg');
    expect($ask->refresh())->state->toBe('done');
    // No table says the name or the phone any more, except the sealed history, which says so on its page.
    foreach (['privacy_requests', 'farmer_consents', 'farmers'] as $table) {
        expect(json_encode(DB::table($table)->get()))->not->toContain('Thandi')->not->toContain('821234567');
    }
    expect(HistoryEntry::where('action', 'privacy.erased')->count())->toBe(1);
});

it('lets the farmer stay until the last day', function (): void {
    $ask = app(Rights::class)->ask($this->user, $this->thandi, 'erase', null, 'page');
    app(Rights::class)->agreeToErase($this->nomvula, $ask);
    $this->actingAs($this->user)->post("/my/data/{$ask->id}/back");
    $this->travel(8)->days();
    expect(app(Rights::class)->eraseWhoWaited())->toBe(0)->and($ask->refresh()->state)->toBe('taken');
    $other = person('farmer', $this->at['ward'], 'Nomsa');
    $this->actingAs($other)->post("/my/data/{$ask->id}/back")->assertNotFound();
});

it('does not erase while money or plants are on the way', function (): void {
    DB::table('wishes')->insert(['id' => $wish = (string) Str::uuid7(), 'farmer_id' => $this->thandi->id, 'area_id' => $this->at['ward']->id, 'area_path' => $this->at['ward']->path, 'thing' => 'crop:x', 'week' => today(), 'asked' => 10, 'by_name' => 'x', 'state' => 'set', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('pay_backs')->insert(['id' => (string) Str::uuid7(), 'farmer_id' => $this->thandi->id, 'area_path' => $this->at['ward']->path, 'what' => 'Feed', 'cents' => 5000, 'left' => 5000, 'part' => 20, 'state' => 'agreed', 'by_name' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    $ask = app(Rights::class)->ask($this->user, $this->thandi, 'erase', null, 'page');
    $this->actingAs($this->nomvula)->post("/hq/privacy/{$ask->id}", ['what' => 'erase'])->assertSessionHasErrors('answer');
    expect($ask->refresh()->state)->toBe('open');
});

it('needs a second person when an officer asked', function (): void {
    $this->actingAs($this->sipho)->post("/hq/farmers/{$this->thandi->id}/rights", ['kind' => 'erase'])->assertSessionHasNoErrors();
    $ask = Ask::sole();
    $both = person('privacy-officer', null, 'Both');
    $own = app(Rights::class);
    $ask->update(['asked_by_id' => $both->id, 'asked_by' => 'Both']);
    $this->actingAs($both)->post("/hq/privacy/{$ask->id}", ['what' => 'erase'])->assertSessionHasErrors('answer');
    expect($ask->refresh()->state)->toBe('open');
});

it('brings a mistake to the ward, and only the privacy officer may say no', function (): void {
    $this->actingAs($this->user)->post('/my/data', ['kind' => 'correct'])->assertSessionHasErrors('words');
    $this->actingAs($this->user)->post('/my/data', ['kind' => 'correct', 'words' => 'I was born in 1981.'])->assertSessionHasNoErrors();
    $ask = Ask::sole();
    $stranger = person('field-officer', $this->at['otherWard'], 'Zama');
    $this->actingAs($stranger)->get("/hq/privacy/{$ask->id}")->assertNotFound();
    $this->actingAs($this->sipho)->get('/hq/privacy')->assertInertia(fn (Page $page) => $page->has('asks', 1)->where('asks.0.name', 'Thandi Nkosi'));
    $this->actingAs($this->sipho)->post("/hq/privacy/{$ask->id}", ['what' => 'refuse', 'answer' => 'No time'])->assertForbidden();
    $this->actingAs($this->sipho)->post("/hq/privacy/{$ask->id}", ['what' => 'done', 'answer' => 'We changed the year.'])->assertSessionHasNoErrors();
    $this->actingAs($this->user)->get('/my/data')->assertInertia(fn (Page $page) => $page->where('asks.0.state', 'done')->where('asks.0.answer', 'We changed the year.'));
});

it('takes a request from the field without network, once', function (): void {
    $this->sipho->update(['phone' => '+27820000002']);
    $token = signInPhone();
    $id = (string) Str::uuid7();
    $data = ['id' => $id, 'farmer' => $this->thandi->id, 'kind' => 'stop', 'words' => 'No more SMS in the evening.'];
    expect(array_column(sendWork($token, piece('privacy.ask', $data), piece('privacy.ask', $data)), 'status'))->toBe(['done', 'done'])->and(Ask::count())->toBe(1);
});

it('walks through a leak, and does not close before everybody was told', function (): void {
    $this->actingAs($this->nomvula)->post('/hq/privacy/breaches', ['title' => 'A lost laptop', 'what' => 'A laptop was stolen from a car.', 'data' => ['names', 'phones'], 'people' => 'About 200', 'found_at' => now()->subHours(3)->toIso8601String()])->assertSessionHasNoErrors();
    $breach = Breach::sole();
    $step = fn (string $key, string $words) => $this->actingAs($this->nomvula)->post("/hq/privacy/breaches/{$breach->id}/{$key}", ['words' => $words]);
    $step('learned', 'Lock the laptops.')->assertSessionHasErrors('words');
    $step('stopped', 'The account was closed.')->assertSessionHasNoErrors();
    $step('regulator', 'SC-123')->assertSessionHasNoErrors();
    $step('told', 'An SMS to all 200.')->assertSessionHasNoErrors();
    $step('learned', 'Laptops are locked now.')->assertSessionHasNoErrors();
    expect($breach->refresh()->closed_at)->not->toBeNull()->and($breach->toPage()['hours'])->toBe(3);
    $this->actingAs($this->sipho)->get('/hq/privacy/breaches')->assertForbidden();
});

it('tells everybody what we know and who gets it', function (): void {
    $this->get('/privacy')->assertOk()->assertInertia(fn (Page $page) => $page->component('privacy/Notice')->where('services', fn ($all): bool => collect($all)->contains('key', 'speech'))->where('days', 30));
});

it('forgets uploaded lists after 30 days', function (): void {
    Storage::put('lists/a.csv', 'names');
    DB::table('farmer_imports')->insert(['id' => (string) Str::uuid7(), 'area_id' => $this->at['ward']->id, 'added_by' => $this->sipho->id, 'path' => 'lists/a.csv', 'problems' => '[{"name":"Thandi"}]', 'status' => 'done', 'rows' => 1, 'good' => 1, 'added' => 1, 'doubles' => 0, 'created_at' => now()->subDays(31)]);
    FarmersServiceProvider::forgetLists();
    Storage::assertMissing('lists/a.csv');
    expect(DB::table('farmer_imports')->value('problems'))->toBe('[]');
});

it('helps only who proved it and said yes, for half an hour, without money or farm', function (): void {
    $zinhle = person('support-agent', null, 'Zinhle');
    $this->actingAs($zinhle)->postJson('/hq/support/find', ['words' => 'Thandi'])->assertJsonPath('people', []);
    $found = $this->actingAs($zinhle)->postJson('/hq/support/find', ['words' => '082 123 4567'])->assertJsonPath('people.0.name', 'T…');
    expect($found->content())->not->toContain('Nkosi')->not->toContain('Ward 12');
    $open = fn (array $more) => $this->actingAs($zinhle)->post("/hq/support/people/{$this->user->id}", ['question' => 'card', 'answer' => $this->thandi->number, 'why' => 'Cannot sign in', 'yes' => true, ...$more]);
    $open(['yes' => false])->assertSessionHasErrors('yes');
    $open(['answer' => 'T222-2222'])->assertSessionHasErrors('answer');
    $open([])->assertSessionHasNoErrors();
    $look = Look::sole();
    $page = $this->actingAs($zinhle)->get("/hq/support/looks/{$look->id}")->assertInertia(fn (Page $page) => $page->where('facts.name', 'Thandi Nkosi')->missing('facts.money'));
    $this->actingAs(person('support-agent', null, 'Other'))->get("/hq/support/looks/{$look->id}")->assertNotFound();
    $this->actingAs($zinhle)->post("/hq/support/looks/{$look->id}/correct", ['words' => 'My year is wrong'])->assertSessionHasNoErrors();
    expect(Ask::sole()->kind)->toBe('correct')->and(HistoryEntry::where('action', 'support.looked')->sole()->reason)->toBe('Cannot sign in');
    $this->travel(31)->minutes();
    $this->actingAs($zinhle)->get("/hq/support/looks/{$look->id}")->assertInertia(fn (Page $page) => $page->where('facts', null));
    $this->actingAs($zinhle)->post("/hq/support/looks/{$look->id}/sign-out")->assertSessionHasErrors();
    $this->actingAs($zinhle)->get("/hq/farmers/{$this->thandi->id}")->assertForbidden();
});

it('stops a helper who guesses', function (): void {
    $zinhle = person('support-agent', null, 'Zinhle');
    foreach (['1970', '1971', '1972'] as $year) {
        $this->actingAs($zinhle)->post("/hq/support/people/{$this->user->id}", ['question' => 'born', 'answer' => $year, 'why' => 'A test', 'yes' => true])->assertSessionHasErrors('answer');
    }
    $this->actingAs($zinhle)->post("/hq/support/people/{$this->user->id}", ['question' => 'born', 'answer' => '1980', 'why' => 'A test', 'yes' => true])->assertSessionHasErrors('answer');
    expect(Look::count())->toBe(0)->and(HistoryEntry::where('action', 'support.wrong')->count())->toBe(3);
});

it('takes calls for help, also from who cannot sign in, and one helper for each', function (): void {
    $this->get('/help')->assertOk()->assertInertia(fn (Page $page) => $page->component('support/Help')->has('topics'));
    foreach ([1, 2] as $_) {
        $this->post('/help', ['name' => 'Nomsa', 'phone' => '082 555 0101', 'about' => 'sign-in'])->assertSessionHasNoErrors();
    }
    $call = Call::sole();
    [$one, $two] = [person('support-agent', null, 'Zinhle'), person('support-agent', null, 'Musa')];
    $this->actingAs($one)->post("/hq/support/calls/{$call->id}/take")->assertSessionHasNoErrors();
    $this->actingAs($two)->post("/hq/support/calls/{$call->id}/take")->assertSessionHasErrors('answer');
    $this->actingAs($two)->post("/hq/support/calls/{$call->id}/done", ['answer' => 'Helped'])->assertSessionHasErrors('answer');
    $this->actingAs($one)->post("/hq/support/calls/{$call->id}/done", ['answer' => 'A new SMS came.'])->assertSessionHasNoErrors();
    expect($call->refresh()->state)->toBe('done');
});

it('hides small groups, and the one that would give them away', function (): void {
    expect(Count::hide(['a' => 4, 'b' => 30, 'c' => 80]))->toBe(['a' => null, 'b' => null, 'c' => 80])->and(Count::hide(['a' => 3, 'b' => 4, 'c' => 80]))->toBe(['a' => null, 'b' => null, 'c' => 80])
        ->and(Count::hide(['a' => 12, 'b' => 30]))->toBe(['a' => 12, 'b' => 30])->and(Count::part(3, 50))->toBeNull()->and(Count::part(45, 50))->toBeNull()->and(Count::part(25, 50))->toBe(50)->and(Count::part(2, 5))->toBeNull()->and(Count::few(0))->toBe(0);
});

it('shows a funder the own programme without a name, and a link that ends', function (): void {
    $farmers = app(Farmers::class);
    foreach (range(1, 14) as $n) {
        $farmers->add($this->sipho, $this->at['ward'], ['name' => "Farmer {$n}", 'farms' => ['eggs'], 'sex' => $n < 11 ? 'woman' : 'man', 'born' => 2000]);
    }
    $admin = person('programme-administrator', null, 'Sibusiso');
    $khoza = person('funder', null, 'Dr Khoza');
    $form = ['name' => 'Food for schools', 'funder' => 'Khoza Fund', 'from' => today()->subMonths(2)->toDateString(), 'to' => today()->addYear()->toDateString(), 'areas' => [$this->at['region']->id], 'people' => [$khoza->id], 'goals' => ['farmers' => 100]];
    $this->actingAs($admin)->post('/hq/funders', $form)->assertSessionHasNoErrors();
    $programme = Programme::sole();
    expect($programme->sums)->toMatchArray(['farmers' => 15, 'women' => null, 'young' => null])->and(json_encode($programme->sums))->not->toContain('Thandi');
    $this->actingAs($khoza)->get('/results')->assertRedirect("/results/programme/{$programme->id}");
    $this->actingAs($khoza)->get("/results/programme/{$programme->id}")->assertInertia(fn (Page $page) => $page->component('funders/Results')->where('programme.sums.farmers', 15));
    $this->actingAs(person('funder', null, 'Another'))->get("/results/programme/{$programme->id}")->assertNotFound();
    $this->actingAs($khoza)->get('/hq/funders')->assertForbidden();

    $this->actingAs($admin)->post("/hq/funders/{$programme->id}/links", ['for' => 'The board', 'days' => 7])->assertSessionHasNoErrors();
    $address = session('link');
    auth()->logout();
    $this->get($address)->assertOk()->assertInertia(fn (Page $page) => $page->component('funders/Results'));
    $this->travel(8)->days();
    $this->get($address)->assertInertia(fn (Page $page) => $page->component('funders/Over'));
    $this->get('/results/'.str_repeat('a', 40))->assertInertia(fn (Page $page) => $page->component('funders/Over'));
});

it('sets up a new customer in six steps, and says what is missing', function (): void {
    $asha = owner();
    $this->actingAs($asha)->get('/hq/start')->assertInertia(fn (Page $page) => $page->component('hq/Start')->where('step', 'look'));
    $go = fn (string $step, array $data) => $this->actingAs($asha)->post("/hq/start/{$step}", $data)->assertSessionHasNoErrors();
    $go('look', ['name' => 'Green Valley', 'look' => 'blue']);
    $go('areas', ['provinces' => ['Limpopo', 'KwaZulu-Natal'], 'regions' => 2, 'wards' => 3]);
    $limpopo = Area::where('name', 'Limpopo')->sole();
    expect(Area::where('path', 'like', $limpopo->path.'%')->where('level', 'ward')->count())->toBe(6)
        // KwaZulu-Natal had two regions already, and nothing came on top.
        ->and(Area::where('parent_id', $this->at['province']->id)->count())->toBe(2);
    $this->actingAs($asha)->post('/hq/start/people', ['people' => [['name' => 'Ayanda', 'phone' => 'abc', 'role' => 'national-executive']]])->assertSessionHasErrors('people.0.phone');
    $go('people', ['people' => [['name' => 'Ayanda', 'phone' => '082 999 0001', 'role' => 'national-executive'], ['name' => 'Sbu', 'phone' => '082 999 0002', 'role' => 'programme-administrator']]]);
    $go('modules', ['package' => 'money']);
    expect(app(ModuleManager::class)->isOn('budgets'))->toBeTrue()->and(app(ModuleManager::class)->isOn('market'))->toBeFalse();
    $go('languages', ['skip' => true]);
    $go('contact', ['name' => 'Nomvula', 'contact' => 'nomvula@example.com']);
    expect(app(Setup::class)->next())->toBeNull()->and(app(Settings::class)->get('languages.wanted'))->toBeNull();
    $this->actingAs($asha)->get('/hq/start')->assertInertia(fn (Page $page) => $page->where('step', 'list')->where('needs', fn ($all): bool => collect($all)->firstWhere('key', 'leaders')['done'] === true && collect($all)->firstWhere('key', 'sms')['done'] === false));
    $this->actingAs($this->sipho)->get('/hq/start')->assertForbidden();
});
