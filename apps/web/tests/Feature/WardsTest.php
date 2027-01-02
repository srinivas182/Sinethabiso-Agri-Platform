<?php

use App\Platform\Field\WardParts;
use App\Platform\History\HistoryEntry;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Crops;
use Modules\Dashboards\CountWard;
use Modules\Dashboards\Measures;
use Modules\Farmers\Farmer;
use Modules\Farmers\Farmers;
use Modules\Visits\Rounds;
use Modules\Visits\Task;
use Modules\Visits\Visit;

beforeEach(function (): void {
    $this->travelTo('2027-01-15 10:00');
    foreach (['training', 'crops', 'livestock', 'weighing', 'visits', 'dashboards'] as $module) {
        app(ModuleManager::class)->switch($module, true);
    }
    $this->at = places();
    $this->sipho = person('field-officer', $this->at['ward'], 'Sipho');
    $this->boss = person('ward-manager', $this->at['ward'], 'Naledi');
    $this->themba = person('regional-manager', $this->at['region'], 'Themba');
});

/** @param array<string, mixed> $more */
function neighbour(string $name, string $at = 'ward', array $more = []): Farmer
{
    return app(Farmers::class)->add(test()->sipho, test()->at[$at], ['name' => $name, 'farms' => ['vegetables'], ...$more]);
}

/** @param array<string, mixed> $more */
function visited(Farmer $farmer, int $daysAgo = 0, string $state = 'good', array $more = []): Visit
{
    return app(Rounds::class)->visit(test()->sipho, $farmer, ['state' => $state, 'about' => ['crops'], 'note' => $state === 'help' ? 'Dry' : null, ...$more], now()->subDays($daysAgo));
}

function names(string $at = 'ward'): array
{
    return array_map(fn (array $one): string => "{$one['name']}:{$one['why']}", app(Rounds::class)->toVisit(test()->at[$at]));
}

it('puts who needs help first, then whom we promised it, then who never saw anybody, then who waits longest', function (): void {
    foreach (['Anna', 'Bheki', 'Cindy', 'Dumi', 'Elsie', 'Fana'] as $name) {
        $all[$name] = neighbour($name);
    }
    visited($all['Anna'], 40);
    visited($all['Bheki'], 50);
    visited($all['Cindy'], 9, 'good', ['next' => '2027-01-14']);
    visited($all['Dumi'], 3, 'help');
    visited($all['Elsie'], 2);
    expect(names())->toBe(['Dumi:help', 'Cindy:promised', 'Fana:never', 'Bheki:long', 'Anna:long']);

    // An old visit that arrives late hides nothing. A new one does.
    visited($all['Dumi'], 20);
    expect(names()[0])->toBe('Dumi:help');
    visited($all['Dumi']);
    expect(names()[0])->toBe('Cindy:promised');

    // Somebody sent a photo of worms. Now she comes first, with the reason.
    app(Crops\StartContent::class)->add();
    Crops\Crop::query()->update(['published_at' => now()]);
    $farm = app(Crops\Farm::class);
    $farm->problem($this->sipho, $farm->plant($this->sipho, $all['Elsie'], Crops\Crop::where('key', 'spinach')->sole(), ['planted_on' => '2026-12-20', 'plants' => 20]), 'worms', null);
    expect(app(Rounds::class)->toVisit($this->at['ward'])[0])->toMatchArray(['name' => 'Elsie', 'why' => 'help', 'text' => 'Worms']);
});

it('writes a visit on the website, and only in the own ward', function (): void {
    $thandi = neighbour('Thandi');
    $far = neighbour('Far away', 'farWard');
    $this->actingAs($this->sipho)->post("/hq/farmers/{$thandi->id}/visits", ['about' => []])->assertSessionHasErrors(['state' => 'Choose how the farm is.']);
    $this->post("/hq/farmers/{$thandi->id}/visits", ['state' => 'help', 'about' => ['water']])->assertSessionHasErrors(['note' => 'Write what is wrong, in a few words.']);
    $this->post("/hq/farmers/{$thandi->id}/visits", ['state' => 'help', 'about' => ['water'], 'note' => 'The pump is broken', 'next' => '2027-01-18', 'day' => '2027-01-14'])->assertSessionHasNoErrors();
    $this->post("/hq/farmers/{$far->id}/visits", ['state' => 'good', 'about' => []])->assertNotFound();
    expect(Visit::sole())->state->toBe('help')->by_name->toBe('Sipho')->and(Visit::sole()->visited_on->toDateString())->toBe('2027-01-14');
    $this->get('/hq/visits?show=help')->assertInertia(fn (Page $page) => $page->component('visits/Index')->where('visits.0.farmer.name', 'Thandi')->where('visits.0.note', 'The pump is broken'));
    $this->get("/hq/farmers/{$thandi->id}")->assertInertia(fn (Page $page) => $page->where('parts.visits.0.next', '2027-01-18'));
    $this->actingAs(person('national-executive'))->get('/hq/visits')->assertForbidden();
    expect(HistoryEntry::where('action', 'farmer.visited')->sole()->subject_name)->toBe($thandi->number);
});

it('gives a job to somebody of the ward, who does it once', function (): void {
    $thandi = neighbour('Thandi');
    $ward = $this->at['ward'];
    $url = "/hq/jobs/ward/{$ward->id}";
    $job = ['kind' => 'visit', 'for' => $this->sipho->id, 'farmer' => $thandi->id, 'due' => '2027-01-16'];
    $this->actingAs($this->boss)->getJson("{$url}?search=tha")->assertJsonPath('farmers.0.name', 'Thandi')->assertJsonCount(2, 'team');
    $this->post($url, [...$job, 'farmer' => null])->assertSessionHasErrors(['farmer' => 'Choose the farmer.']);
    $this->post($url, ['kind' => 'other', 'for' => $this->sipho->id, 'due' => '2027-01-16'])->assertSessionHasErrors(['words' => 'Write what should be done.']);
    $this->post($url, [...$job, 'due' => '2027-01-14'])->assertSessionHasErrors(['due' => 'This day is over.']);
    $this->post($url, [...$job, 'for' => $this->themba->id])->assertSessionHasErrors(['for' => 'This person does not work here any more.']);
    $this->post($url, $job)->assertSessionHasNoErrors();
    $this->post("/hq/jobs/ward/{$this->at['farWard']->id}", $job)->assertNotFound();
    $this->actingAs($this->sipho)->post($url, $job)->assertForbidden();

    $this->get('/hq/jobs')->assertInertia(fn (Page $page) => $page->component('visits/Jobs')->has('jobs', 1)->where('jobs.0.farmer.name', 'Thandi')->where('jobs.0.finish', true)->where('jobs.0.back', false)->where('wards', []));
    expect(app(Rounds::class)->toVisit($ward)[0]['goes'])->toBe('Sipho');
    // Going there is enough. Nobody ticks it off a second time.
    visited($thandi);
    expect(Task::sole()->done_by)->toBe('Sipho');
    $this->post('/hq/jobs/'.Task::sole()->id.'/done')->assertSessionHasErrors(['answer' => 'Sipho did this already.']);

    $this->actingAs($this->boss)->post($url, ['kind' => 'other', 'words' => 'Count the crates', 'for' => $this->boss->id, 'due' => '2027-01-15'])->assertSessionHasNoErrors();
    $other = Task::query()->open()->sole();
    $this->actingAs($this->sipho)->post("/hq/jobs/{$other->id}/done")->assertNotFound();
    $this->travel(2)->days();
    $this->withSession(['signed_in_at' => now()->getTimestamp()]);
    $this->actingAs($this->boss)->get('/hq/jobs?show=late')->assertInertia(fn (Page $page) => $page->has('jobs', 1)->where('jobs.0.late', true));
    $this->post("/hq/jobs/{$other->id}/back")->assertSessionHasNoErrors();
    expect(Task::query()->open()->count())->toBe(0)->and(HistoryEntry::where('subject_type', 'task')->count())->toBe(4);
});

it('shows a ward manager the day on one page, the most important thing on top', function (): void {
    $ward = $this->at['ward'];
    $thandi = neighbour('Thandi');
    visited(neighbour('Nomsa'), 40);
    $this->actingAs($this->boss)->get('/hq/wards')->assertRedirect("/hq/wards/{$ward->id}");
    $this->get("/hq/wards/{$ward->id}")->assertInertia(fn (Page $page) => $page->component('wards/Show')->where('lead', '2 farmers were not asked everything.')->where('state', 'none')
        ->where('toVisit.0.name', 'Thandi')->where('numbers.farmers', 2)->where('numbers.visited', 0)->where('can', ['jobs' => true, 'farmers' => true, 'farms' => false])->has('team', 2));

    app(Rounds::class)->give($this->boss, $ward, ['kind' => 'call', 'for' => $this->sipho->id, 'farmer' => $thandi->id, 'due' => '2027-01-15']);
    DB::table('animal_alarms')->insert(['id' => (string) Str::uuid7(), 'area_id' => $ward->id, 'area_path' => $ward->path, 'about' => 'birds', 'farms' => 3, 'created_at' => now(), 'updated_at' => now()]);
    $this->travel(1)->days();
    $this->withSession(['signed_in_at' => now()->getTimestamp()]);
    $this->get("/hq/wards/{$ward->id}")->assertInertia(fn (Page $page) => $page->where('lead', '3 things wait. First: many birds die on 3 farms.')->where('waiting.0.tone', 'bad')->where('waiting.1.title', 'One job is late'));
    $this->get("/hq/wards/{$this->at['farWard']->id}")->assertNotFound();
    $this->get("/hq/wards/{$this->at['region']->id}")->assertNotFound();

    // Who sees numbers and no people gets no name on this page.
    $this->actingAs(person('national-executive', null, 'Ayanda'))->get("/hq/wards/{$ward->id}")->assertInertia(fn (Page $page) => $page->where('toVisit', [])->where('waiting', [])->where('can.farmers', false)->where('numbers.farmers', 2))->assertDontSee('Thandi');
    $this->get("/hq/wards/{$ward->id}/map")->assertNotFound();
    $this->actingAs($this->sipho)->get('/hq/wards')->assertForbidden();
});

it('compares wards in parts of a hundred, and says why', function (): void {
    expect(Measures::judge(['farmers' => 4, 'visited' => 0])[0])->toBe('none')
        ->and(Measures::judge(['farmers' => 10, 'visited' => 8, 'asked' => 10])[0])->toBe('good')
        ->and(Measures::judge(['farmers' => 10, 'visited' => 8, 'asked' => 10, 'alarms' => 1])[0])->toBe('bad')
        ->and(Measures::judge(['farmers' => 10, 'visited' => 1, 'asked' => 10])[0])->toBe('watch')
        ->and(Measures::why(['farmers' => 10, 'visited' => 5, 'asked' => 1]))->toBe(['consent', 'visits'])
        ->and(Measures::of(['farmers' => 10])['visits']['value'])->toBeNull()
        ->and(Measures::of(['jobs_due' => 1, 'jobs_in_time' => 0])['jobs']['value'])->toBeNull();

    $all = ['photo' => false, 'place' => false, 'messages' => true, 'share' => false];
    foreach (range(1, 5) as $n) {
        visited(app(Farmers::class)->add($this->sipho, $this->at['ward'], ['name' => "Good {$n}", 'farms' => []], $all));
        neighbour("Alone {$n}", 'otherWard');
    }
    foreach (['ward', 'otherWard', 'farWard'] as $at) {
        CountWard::count($this->at[$at], app(WardParts::class));
    }
    DB::table('ward_weeks')->insert(['area_id' => $this->at['ward']->id, 'week' => '2026-12-14', 'score' => 40, 'numbers' => '{}']);
    $this->actingAs($this->themba)->get('/hq/wards')->assertInertia(fn (Page $page) => $page->component('wards/Index')->has('wards', 2)
        ->where('wards.0.name', 'Ward 31')->where('wards.0.state', 'bad')->where('wards.0.why', ['visits', 'training', 'consent'])->where('wards.0.manager', null)
        ->where('wards.1.measures.visits', [100, 'good'])->where('wards.1.change', fn ($change) => $change > 0)->where('wards.1.manager.name', 'Naledi')->where('jobs', true));
    $this->get('/hq/wards?by=visits&search=12')->assertInertia(fn (Page $page) => $page->has('wards', 1)->where('by', 'visits'));
    $this->actingAs(person('national-executive'))->get('/hq/wards')->assertInertia(fn (Page $page) => $page->has('wards', 3)->where('wards.2.state', 'none')->where('jobs', true));
});

it('draws only the farms of who said yes to the place', function (): void {
    $here = fn (string $name, float $south, float $east) => neighbour($name, 'ward', ['latitude' => $south, 'longitude' => $east]);
    $north = $here('Anna', -28.10, 31.10);
    $here('Bheki', -28.20, 31.20);
    $here('Cindy', -28.20, 31.2001);
    neighbour('Dumi');
    visited($north);
    $url = "/hq/wards/{$this->at['ward']->id}/map";
    $this->actingAs($this->boss)->get($url)->assertInertia(fn (Page $page) => $page->component('wards/Map')->where('without', 1)->has('cells', 2)
        ->where('cells.0', ['x' => 0, 'y' => 5, 'farmers' => 1, 'state' => 'good', 'farms' => 'vegetables'])->where('cells.1.farmers', 2)->where('cells.1.state', 'due')->where('farmers', []));
    $this->get("{$url}?cell=5-0")->assertInertia(fn (Page $page) => $page->has('farmers', 2)->where('farmers.0.name', 'Bheki'));
});

it('takes visits and jobs from a phone', function (): void {
    app(ModuleManager::class)->switch('field-app', true);
    $this->sipho->update(['phone' => '+27820000002']);
    $thandi = neighbour('Thandi');
    $task = app(Rounds::class)->give($this->boss, $this->at['ward'], ['kind' => 'other', 'words' => 'Count the crates', 'for' => $this->sipho->id, 'due' => '2027-01-15']);
    $token = signInPhone();
    $this->withToken($token)->getJson('/api/v1/sync')->assertJsonPath('news.round.value.jobs.0.words', 'Count the crates')->assertJsonPath('news.round.value.visits', true)->assertJsonPath('farmers.0.visit', null);
    $visit = ['id' => (string) Str::uuid7(), 'farmer' => $thandi->id, 'state' => 'watch', 'about' => ['water'], 'note' => null, 'next' => '2027-01-22', 'card' => true];
    $sent = sendWork($token, piece('visit.add', $visit), piece('visit.add', $visit), piece('visit.add', [...$visit, 'id' => (string) Str::uuid7(), 'state' => 'x']), piece('job.done', ['task' => $task->id, 'answer' => '40 crates']), piece('job.done', ['task' => $task->id]));
    expect(array_map(fn (array $one): string => $one['message'] ?? $one['status'], $sent))->toBe(['done', 'This visit was sent before.', 'Choose how the farm is.', 'done', 'Sipho did this already.'])
        ->and($task->refresh()->answer)->toBe('40 crates')->and(Visit::sole()->card)->toBeTrue();
    $this->withToken($token)->getJson('/api/v1/sync')->assertJsonPath('farmers.0.visit', ['last' => '2027-01-15', 'state' => 'watch', 'next' => '2027-01-22', 'by' => 'Sipho'])->assertJsonPath('news.round.value.jobs', []);
});

it('keeps the last visit when two records become one', function (): void {
    [$keep, $double] = [neighbour('Thandi'), neighbour('Thandi N')];
    visited($keep, 20);
    visited($double, 2, 'watch');
    app(Farmers::class)->merge($keep, $double);
    expect(DB::table('farmer_rounds')->sole())->farmer_id->toBe($keep->id)->last_state->toBe('watch')->and(Visit::where('farmer_id', $keep->id)->count())->toBe(2);
});

it('works when the other modules are off', function (): void {
    foreach (['training', 'weighing', 'livestock', 'crops', 'visits'] as $module) {
        app(ModuleManager::class)->switch($module, false);
    }
    neighbour('Thandi');
    $this->actingAs($this->boss)->get("/hq/wards/{$this->at['ward']->id}")->assertInertia(fn (Page $page) => $page->where('team', null)->where('toVisit', [])->where('values.0.value', null)->where('can.jobs', false));
});

it('sends every ward its own small job', function (): void {
    $this->artisan('schedule:list')->assertSuccessful();
    (new CountWard)->handle(app(ModuleManager::class), app(WardParts::class));
    expect(DB::table('ward_state')->count())->toBe(Area::where('level', 'ward')->count())->and(Assignment::count())->toBeGreaterThan(0);
});
