<?php

use App\Models\User;
use App\Platform\Care\Care;
use App\Platform\History\HistoryEntry;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use App\Platform\People\Roles;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Farmers\Farmers;
use Modules\Pilot\Advice;
use Modules\Pilot\Count;
use Modules\Pilot\Pilot;

beforeEach(function (): void {
    $this->travelTo('2027-06-16 10:00'); // a Wednesday
    foreach (['farmers', 'pilot', 'support'] as $module) {
        app(ModuleManager::class)->switch($module, true);
    }
    $region = Area::nation()->addBelow('Limpopo')->addBelow('Region 7');
    $this->ward = $region->addBelow('Ward 12');
    $this->other = $region->addBelow('Ward 31');
    $who = function (string $role, Area $area): User {
        $user = User::factory()->create(['name' => $role]);
        Assignment::create(['user_id' => $user->id, 'role' => $role, 'area_id' => $area->id]);

        return $user;
    };
    $this->boss = $who('national-executive', Area::nation());
    $this->naledi = $who('ward-manager', $this->ward);
    $this->sipho = $who('field-officer', $this->ward);
    $this->farmer = $who('farmer', $this->ward);
    $this->stranger = $who('ward-manager', $this->other);
});

function pilotPlanned(): Pilot
{
    test()->actingAs(test()->boss)->post('/hq/pilot', ['name' => 'First wards', 'wards' => [test()->ward->id], 'weeks' => 6])->assertRedirect('/hq/pilot');

    return Pilot::sole();
}

it('plans a pilot, goes through the start list, and needs a reason to start too early', function (): void {
    $this->actingAs($this->boss)->post('/hq/pilot', ['name' => 'X', 'wards' => [Area::nation()->id], 'weeks' => 6])->assertSessionHasErrors('work');
    $pilot = pilotPlanned();
    $this->post('/hq/pilot', ['name' => 'Another', 'wards' => [$this->other->id], 'weeks' => 6])->assertSessionHasErrors(['work' => 'There is a pilot already. Finish it first.']);

    // The manager of the ward signs for her ward. The program sees some things by itself, and nobody can sign those.
    $this->actingAs($this->naledi)->put("/hq/pilot/{$pilot->id}/wards/{$this->ward->id}/scale", ['done' => true])->assertSessionHasNoErrors();
    $this->put("/hq/pilot/{$pilot->id}/wards/{$this->ward->id}/people", ['done' => true])->assertSessionHasErrors('work');
    $this->get('/hq/pilot')->assertInertia(fn (Page $page) => $page->component('pilot/Index')->where('wards.0.steps.scale.by', 'ward-manager')->where('wards.0.steps.people', null)->where('wards.0.note', '0 of 2 people signed in')->where('leads', false)->where('needs', 0));
    $this->put("/hq/pilot/{$pilot->id}/wards/{$this->ward->id}/scale", ['done' => false]);
    expect(json_decode(DB::table('pilot_wards')->value('steps'), true))->toBe([]);
    $this->post("/hq/pilot/{$pilot->id}/start", ['why' => 'I want it'])->assertForbidden();
    // Another ward sees nothing of it.
    $this->actingAs($this->stranger)->get('/hq/pilot')->assertNotFound();
    $this->put("/hq/pilot/{$pilot->id}/wards/{$this->ward->id}/scale", ['done' => true])->assertNotFound();

    $this->actingAs($this->boss)->post("/hq/pilot/{$pilot->id}/start")->assertSessionHasErrors('work');
    $this->post("/hq/pilot/{$pilot->id}/start", ['why' => 'The lawyer reads until Friday'])->assertSessionHasNoErrors();
    expect($pilot->refresh()->state)->toBe('runs')->and($pilot->why_anyway)->toBe('The lawyer reads until Friday')->and($pilot->week())->toBe(1);
});

it('asks each person once a week, and shows nobody who said what', function (): void {
    $pilot = pilotPlanned();
    $this->actingAs($this->sipho)->get('/home')->assertInertia(fn (Page $page) => $page->where('asksWeek', false));
    $this->get('/my/week')->assertRedirect('/home');
    $this->actingAs($this->boss)->post("/hq/pilot/{$pilot->id}/start", ['why' => 'We try it now']);

    $this->actingAs($this->sipho)->get('/home')->assertInertia(fn (Page $page) => $page->where('asksWeek', true));
    $this->post('/my/week', ['easy' => 'so', 'wrong' => ['net'], 'words' => 'Nothing behind the hill'])->assertRedirect('/my/week');
    $this->post('/my/week', ['easy' => 'hard', 'wrong' => ['net', 'phone'], 'words' => 'Nothing behind the hill'])->assertRedirect('/my/week');
    $this->get('/home')->assertInertia(fn (Page $page) => $page->where('asksWeek', false));
    // What a farmer writes in words is not taken, so that nothing private gets in.
    $this->actingAs($this->farmer)->post('/my/week', ['easy' => 'hard', 'wrong' => ['money'], 'words' => 'My name is Thandi'])->assertRedirect('/my/week');
    $this->actingAs($this->stranger)->post('/my/week', ['easy' => 'easy'])->assertSessionHasErrors('work');
    expect(DB::table('pilot_answers')->count())->toBe(2)->and(DB::table('pilot_answers')->where('farmer', true)->value('words'))->toBeNull();

    $this->actingAs($this->boss)->get('/hq/pilot')->assertInertia(fn (Page $page) => $page->where('said.people', 2)->where('said.wrong', [])->where('said.words', []));
    foreach (range(1, 3) as $n) {
        $one = User::factory()->create();
        Assignment::create(['user_id' => $one->id, 'role' => 'trainer', 'area_id' => $this->ward->id]);
        $this->actingAs($one)->post('/my/week', ['easy' => 'easy', 'wrong' => ['net']]);
    }
    app(Count::class)->keep($pilot->refresh());
    $this->actingAs($this->boss)->get('/hq/pilot')->assertDontSee('field-officer')->assertInertia(fn (Page $page) => $page->where('said.people', 5)->where('said.wrong.0', ['key' => 'money', 'n' => 1])->where('said.words', ['Nothing behind the hill'])
        ->where('weeks.0.numbers.easy', ['good' => 3, 'all' => 5]));
    $this->travel(1)->weeks();
    $this->actingAs($this->sipho)->get('/home')->assertInertia(fn (Page $page) => $page->where('asksWeek', true));
});

it('counts only the wards of the pilot', function (): void {
    $pilot = pilotPlanned();
    $add = fn (Area $area, string $name) => app(Farmers::class)->add($this->sipho, $area, ['name' => $name, 'phone' => null, 'farms' => ['eggs'], 'face' => 1, 'adults' => 1, 'children' => 0], []);
    $add($this->ward, 'Nomsa');
    $add($this->other, 'Jabu');
    app(ModuleManager::class)->switch('training', true);
    $this->sipho->forceFill(['last_sign_in_at' => now()])->save();
    $this->stranger->forceFill(['last_sign_in_at' => now()])->save();
    expect(app(Count::class)->now($pilot))->toMatchArray(['used' => ['good' => 1, 'all' => 2], 'trained' => ['good' => 0, 'all' => 1], 'easy' => ['good' => 0, 'all' => 0]]);
});

it('says go on only when everything was measured and is good, two weeks long', function (): void {
    $goals = array_map(fn (array $one): int => $one[1], Count::GOALS);
    $week = fn (int $part, array $more = []): array => ['week' => 'x', 'numbers' => [...array_map(fn () => ['good' => $part, 'all' => 100], $goals), ...$more]];
    $say = fn (array ...$weeks): string => Advice::of($goals, $weeks)['say'];
    expect($say($week(99), $week(99), $week(99)))->toBe('early')
        ->and($say($week(99), $week(99), $week(10), $week(10)))->toBe('go')
        ->and($say($week(99), $week(70), $week(99), $week(99)))->toBe('repair')
        ->and($say($week(40), $week(40), $week(99), $week(99)))->toBe('stop')
        // Three answers say nothing.
        ->and($say($week(99, ['easy' => ['good' => 3, 'all' => 3]]), $week(99), $week(99), $week(99)))->toBe('early')
        ->and(Advice::of($goals, [$week(99), $week(70), $week(99), $week(99)])['missing'])->toContain('slips')->not->toContain('trained');
});

it('is decided by a person with a reason', function (): void {
    $pilot = pilotPlanned();
    $this->post("/hq/pilot/{$pilot->id}/start", ['why' => 'We try it now']);
    $this->put("/hq/pilot/{$pilot->id}/goals", ['goals' => ['used' => 70, 'slips' => 98, 'phones' => 90, 'trained' => 50, 'easy' => 80], 'why' => 'Two people are on leave'])->assertSessionHasNoErrors();
    $this->post("/hq/pilot/{$pilot->id}/decide", ['decision' => 'go', 'why' => 'ok'])->assertSessionHasErrors('why');
    $this->post("/hq/pilot/{$pilot->id}/decide", ['decision' => 'repair', 'why' => 'The network behind the hill is not there yet.'])->assertSessionHasNoErrors();
    expect($pilot->refresh()->state)->toBe('runs');
    $this->post("/hq/pilot/{$pilot->id}/decide", ['decision' => 'go', 'why' => 'Everybody uses it, and it is easy now.'])->assertSessionHasNoErrors();
    expect($pilot->refresh()->state)->toBe('over')->and($pilot->goals['used'])->toBe(70)->and(HistoryEntry::where('action', 'pilot.decided')->count())->toBe(2);
    $this->actingAs($this->sipho)->get('/home')->assertInertia(fn (Page $page) => $page->where('asksWeek', false));
    $this->actingAs($this->boss)->get('/hq/pilot?new=1')->assertInertia(fn (Page $page) => $page->where('pilot', null)->has('choose', 2));
});

it('lets a person sign what no program can see', function (): void {
    $asha = owner();
    $this->actingAs($asha)->put('/hq/start/checks/outside', ['done' => true])->assertSessionHasErrors('who');
    $this->put('/hq/start/checks/outside', ['done' => true, 'who' => 'A company for tests, 3 June'])->assertSessionHasNoErrors();
    $this->put('/hq/start/checks/nothing', ['done' => true, 'who' => 'Somebody'])->assertNotFound();
    $find = fn (string $key) => fn (Page $page) => $page->where('needs', function ($all) use ($key): bool {
        return collect($all)->firstWhere('key', $key)['done'] === true;
    });
    $this->get('/hq/start?step=list')->assertInertia($find('check-outside'));
    app(Care::class)->note(['backup' => ['at' => now()->toIso8601String(), 'mb' => 1, 'elsewhere' => true], 'practice' => ['at' => now()->toIso8601String(), 'ok' => true]]);
    $this->get('/hq/start?step=list')->assertInertia($find('backup'));
    $this->put('/hq/start/checks/outside', ['done' => false]);
    expect(HistoryEntry::where('action', 'start.checked')->count())->toBe(2);
});

it('has a guide for every role, and each picture is there', function (): void {
    $this->actingAs($this->sipho)->get('/guides')->assertInertia(fn (Page $page) => $page->where('open', 'field-officer')->has('guides', 13));
    $all = json_decode((string) file_get_contents(base_path('modules/support/content/guides.json')), true);
    $art = (string) file_get_contents(resource_path('js/art/art.ts'));
    foreach ([...array_merge(...array_column($all['guides'], 'steps')), ...$all['day']] as $step) {
        expect($art)->toMatch('/^\t\'?'.preg_quote($step[0], '/').'\'?: /m');
    }
    $known = array_merge(...array_column($all['guides'], 'roles'));
    $open = array_diff(array_keys(app(Roles::class)->all()), $known);
    // A buyer and a funder have one page each that needs no guide.
    expect(array_values($open))->toBe(['buyer', 'funder']);
});

it('knows that a version to try comes just before the real one', function (): void {
    expect(Care::number('1.0.0-rc.1'))->toBe(999901)->and(Care::number('1.0.0-rc.2'))->toBeLessThan(Care::number('1.0.0'))->toBeGreaterThan(Care::number('0.23.0'));
});
