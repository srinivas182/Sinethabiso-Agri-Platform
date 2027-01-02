<?php

use App\Platform\Field\WardParts;
use App\Platform\History\HistoryEntry;
use App\Platform\Integrations\Connection;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use App\Platform\Settings\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Alerts\Alert;
use Modules\Alerts\FindAlerts;
use Modules\Alerts\Reports;
use Modules\Alerts\SendReports;
use Modules\Alerts\TellPeople;
use Modules\Alerts\WardReport;
use Modules\Dashboards\CountWard;
use Modules\Farmers\Farmers;
use Modules\Visits\Rounds;

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->travelTo('2027-02-10 08:00:00'); // Wednesday
    foreach (['dashboards', 'visits', 'alerts'] as $module) {
        app(ModuleManager::class)->switch($module, true);
    }
    $this->at = places();
    $this->naledi = person('ward-manager', $this->at['ward'], 'Naledi');
    $this->zodwa = person('regional-manager', $this->at['region'], 'Zodwa');
});

/** The kept numbers of a ward, without a single farmer. */
function wardState(Area $ward, array $numbers, string $state = 'good', float $score = 95): void
{
    DB::table('ward_state')->upsert(['area_id' => $ward->id, 'area_path' => $ward->path, 'state' => $state, 'score' => $score, 'numbers' => json_encode(['farmers' => 50, 'visited' => 48, 'asked' => 50, ...$numbers]), 'counted_at' => now()], ['area_id'], ['state', 'score', 'numbers']);
}
function findAlerts(): void
{
    app()->call([new FindAlerts, 'handle']);
}
/** @return list<string> */
function alertsOf($person): array
{
    return Alert::query()->openFor($person)->orderBy('key')->pluck('title')->all();
}
function mailConnected(): void
{
    Connection::create(['provider' => 'brevo', 'credentials' => ['api_key' => 'mail-secret', 'sender' => 'office@example.com'], 'status' => 'works']);
    Http::fake(['api.brevo.com/*' => Http::response(['messageId' => '1'], 201)]);
}

it('tells who leads the ward, once, and forgets it when it is solved', function (): void {
    $auditor = person('internal-auditor');
    wardState($this->at['ward'], ['alarms' => 1]);
    findAlerts();
    findAlerts();
    expect(alertsOf($this->naledi))->toBe(['Many animals die in Ward 12.'])->and(alertsOf($this->zodwa))->toBe([])->and(alertsOf($auditor))->toBe([])->and(Alert::count())->toBe(1);
    $this->actingAs($this->naledi)->get('/hq/alerts')->assertInertia(fn (Page $page) => $page->component('alerts/Index')->has('open', 1)->where('open.0.seen', false)->where('bell', 0));
    $this->get('/hq/alerts')->assertInertia(fn (Page $page) => $page->where('open.0.seen', true));

    wardState($this->at['ward'], ['alarms' => 0]);
    findAlerts();
    expect(alertsOf($this->naledi))->toBe([]);
    // It comes back an hour later: the same alert, and nobody hears it twice.
    wardState($this->at['ward'], ['alarms' => 1]);
    $this->travel(1)->hours();
    findAlerts();
    expect(Alert::sole())->gone_at->toBeNull()->seen_at->not->toBeNull();
});

it('goes one level up after two days, or at once when nobody leads the ward', function (): void {
    wardState($this->at['ward'], ['alarms' => 1]);
    wardState($this->at['otherWard'], ['quiet' => 9]);
    findAlerts();
    expect(alertsOf($this->zodwa))->toBe(['Nobody wrote anything down in Ward 31 for 9 days.']);
    $this->travel(50)->hours();
    findAlerts();
    expect(alertsOf($this->zodwa))->toContain('Many animals die in Ward 12.');
});

it('never floods: many of the same are one line', function (): void {
    foreach (range(1, 8) as $n) {
        wardState($this->at['otherRegion']->addBelow("Ward 9{$n}"), ['quiet' => 10 + $n]);
    }
    $palesa = person('provincial-manager', $this->at['province'], 'Palesa');
    findAlerts();
    findAlerts();
    expect(alertsOf($palesa))->toBe(['Nobody wrote anything down in 8 wards.'])->and(Alert::sole()->href)->toBe('/hq/wards');
});

it('knows missed goals, a fall, late jobs and a late plan', function (): void {
    $ceo = person('group-ceo', name: 'Asanda');
    wardState($this->at['ward'], ['visited' => 20, 'asked' => 10], 'bad', 40);
    DB::table('ward_weeks')->insert(['area_id' => $this->at['otherWard']->id, 'week' => '2027-01-11', 'score' => 95, 'numbers' => '{}']);
    wardState($this->at['otherWard'], ['visited' => 30], 'watch', 70);
    $sipho = person('field-officer', $this->at['ward'], 'Sipho');
    app(Rounds::class)->give($this->naledi, $this->at['ward'], ['kind' => 'other', 'words' => 'Repair the pump', 'for' => $sipho->id, 'due' => '2027-02-10']);
    $this->travel(1)->days();
    $this->withSession(['signed_in_at' => now()->getTimestamp()]);
    DB::table('plans')->insert(['id' => (string) str()->uuid7(), 'area_id' => Area::nation()->id, 'product' => 'crop:x', 'name' => 'Spinach', 'picture' => 'spinach', 'unit' => 'kg', 'from_on' => '2027-02-01', 'to_on' => '2027-04-30', 'amount' => 1000, 'set_by' => 'Ayanda']);
    findAlerts();
    expect(alertsOf($this->naledi))->toBe(['Ward 12 misses its goals.', 'One job is late in Ward 12.'])
        ->and(alertsOf($sipho))->toBe(['One of your jobs is late.'])->and(alertsOf($this->zodwa))->toContain('Ward 31 does worse than 4 weeks ago.')
        ->and(alertsOf($ceo))->toContain('Spinach in South Africa will reach 0% of the plan.')
        ->and(Alert::where('key', "goals:{$this->at['ward']->id}")->value('text'))->toBe('Asked all four questions: 20%, the goal is 95%');
});

it('sends one letter for all, and only bad things at once', function (): void {
    mailConnected();
    wardState($this->at['ward'], ['alarms' => 1]);
    $this->actingAs($this->naledi)->put('/hq/alerts', ['email' => 'now', 'sms' => false])->assertSessionHasNoErrors();
    $this->actingAs($this->zodwa)->put('/hq/alerts', ['email' => 'no', 'sms' => false]);
    wardState($this->at['otherWard'], ['quiet' => 9]);
    findAlerts();
    findAlerts();
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('api-key', 'mail-secret') && $request['to'][0]['email'] === $this->naledi->email && $request['subject'] === 'Many animals die in Ward 12.' && $request['sender']['email'] === 'office@example.com');
    app()->call([new TellPeople('day'), 'handle']);
    Http::assertSentCount(1);
});

it('sends the alerts of a day in the morning to who chose nothing', function (): void {
    mailConnected();
    wardState($this->at['ward'], ['visited' => 20, 'asked' => 10], 'bad', 40);
    findAlerts();
    Http::assertNothingSent();
    app()->call([new TellPeople('day'), 'handle']);
    app()->call([new TellPeople('day'), 'handle']);
    // One for the ward and one for the region, and never the same again.
    Http::assertSentCount(2);
});

it('sends an SMS only to who asked for it, and at most three in a day', function (): void {
    app(ModuleManager::class)->switch('messages', true);
    Connection::create(['provider' => 'bulksms', 'credentials' => ['token_id' => 'a', 'token_secret' => 'b'], 'status' => 'works']);
    Http::fake(['api.bulksms.com/*' => Http::response([], 201)]);
    $this->naledi->update(['phone' => '+27820000004']);
    DB::table('alert_choices')->insert(['user_id' => $this->naledi->id, 'email' => 'no', 'sms' => true]);
    foreach (range(1, 5) as $n) {
        Alert::create(['user_id' => $this->naledi->id, 'key' => "x{$n}", 'kind' => 'animals', 'tone' => 'bad', 'picture' => 'gone', 'title' => "Bad thing {$n}.", 'text' => '', 'href' => '/home', 'created_at' => now()]);
        app()->call([new TellPeople('now'), 'handle']);
    }
    Http::assertSentCount(3);
    Http::assertSent(fn (Request $request): bool => $request[0]['to'] === ['+27820000004'] && str_contains($request[0]['body'], 'Bad thing 1.'));
});

it('lets the ward send its week with words, and the region read it', function (): void {
    for ($n = 0; $n < 6; $n++) {
        app(Farmers::class)->add($this->naledi, $this->at['ward'], ['name' => "F{$n}", 'farms' => []]);
    }
    Area::query()->update(['created_at' => '2027-01-01']);
    $this->actingAs($this->zodwa)->get('/hq/reports')->assertInertia(fn (Page $page) => $page->component('reports/Index')->where('week', '2027-02-01')->where('counts', ['wards' => 2, 'sent' => 0, 'new' => 0])->where('wards.0.mine', false)->where('wards.0.manager.name', 'Naledi'));
    findAlerts();
    expect(alertsOf($this->naledi))->toContain('The week of Ward 12 is not sent.')->and(alertsOf($this->zodwa))->not->toContain('2 wards did not send their week.');
    $this->travel(1)->days();
    $this->withSession(['signed_in_at' => now()->getTimestamp()]);
    findAlerts();
    expect(alertsOf($this->zodwa))->toContain('2 wards did not send their week.');

    $at = "/hq/reports/week/{$this->at['ward']->id}";
    $this->post($at, ['need' => 'x'])->assertForbidden();
    $this->actingAs($this->naledi)->get($at)->assertInertia(fn (Page $page) => $page->component('reports/Week')->where('can.send', true)->where('numbers.farmers', 6));
    $this->post($at, ['good' => 'New farmers', 'need' => 'The scale is broken'])->assertSessionHasNoErrors();
    $this->post($at, [])->assertSessionHasErrors(['report' => 'The week was sent already.']);
    expect(alertsOf($this->naledi))->not->toContain('The week of Ward 12 is not sent.');
    $report = WardReport::sole();
    expect($report)->made_by->toBe('Naledi')->and($report->numbers['farmers'])->toBe(6);
    $this->post("/hq/reports/{$report->id}/read")->assertForbidden();
    $this->actingAs($this->zodwa)->post("/hq/reports/{$report->id}/read", ['answer' => 'A new scale comes on Friday'])->assertSessionHasNoErrors();
    $this->post("/hq/reports/{$report->id}/read")->assertSessionHasErrors(['report' => 'Zodwa read it already.']);
    $this->actingAs($this->naledi)->get($at)->assertInertia(fn (Page $page) => $page->where('report.answer', 'A new scale comes on Friday')->where('report.readBy', 'Zodwa'));
    $this->actingAs(person('regional-manager', $this->at['otherRegion']))->get($at)->assertNotFound();
    expect(HistoryEntry::where('action', 'report.sent')->count())->toBe(1);
});

it('keeps each month and quarter as it was, and sends the reports that people asked for', function (): void {
    mailConnected();
    CountWard::count($this->at['ward'], app(WardParts::class));
    $at = $this->at['region'];
    $this->actingAs($this->zodwa)->put("/hq/reports/orders/{$at->id}", ['every' => 'week', 'on' => true])->assertSessionHasNoErrors();
    $this->put("/hq/reports/orders/{$at->id}", ['every' => 'month', 'on' => true]);
    $this->actingAs($this->naledi)->put("/hq/reports/orders/{$at->id}", ['every' => 'month', 'on' => true])->assertNotFound();
    $run = fn () => app()->call([new SendReports, 'handle']);
    $run();
    Http::assertNothingSent();
    $this->travelTo('2027-04-01 04:10:00');
    $run();
    $run();
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request['subject'], 'The month in Region 7') && str_contains($request['htmlContent'], 'Region 7') && ! str_contains($request['htmlContent'], 'mail-secret'));
    expect(DB::table('kept_reports')->where('area_id', $at->id)->orderBy('every')->get(['every', 'from_on', 'to_on'])->map(fn ($one) => (array) $one)->all())->toBe([['every' => 'month', 'from_on' => '2027-03-01', 'to_on' => '2027-03-31'], ['every' => 'quarter', 'from_on' => '2027-01-01', 'to_on' => '2027-03-31']]);
    $kept = DB::table('kept_reports')->where('area_id', $at->id)->value('id');
    $this->actingAs($this->zodwa)->get("/hq/reports/kept/{$kept}")->assertInertia(fn (Page $page) => $page->component('wards/Report')->where('area.name', 'Region 7')->has('kept.from'));
    $this->actingAs($this->naledi)->get("/hq/reports/kept/{$kept}")->assertNotFound();
    $this->travelTo('2027-04-05 04:10:00');
    $run();
    Http::assertSentCount(2);
    $this->zodwa->assignments()->delete();
    app()->forgetScopedInstances();
    $this->travelTo('2027-04-12 04:10:00');
    $run();
    Http::assertSentCount(2);
    expect(DB::table('report_orders')->where('every', 'week')->count())->toBe(0)->and(Reports::period('quarter')[0]->toDateString())->toBe('2027-01-01');
});

it('gives the list of an area for a spreadsheet, and no formula hides in a name', function (): void {
    $this->at['ward']->update(['name' => '=cmd()']);
    wardState($this->at['ward'], []);
    $csv = $this->actingAs($this->zodwa)->get("/hq/today/{$this->at['region']->id}/table.csv")->assertOk()->streamedContent();
    expect($csv)->toContain("'=cmd()")->toContain('"Visited in 30 days %"');
    $this->actingAs($this->naledi)->get("/hq/today/{$this->at['region']->id}/table.csv")->assertNotFound();
});

it('brings a CEO down to one farm, and the name only with a reason', function (): void {
    $ceo = person('group-ceo', name: 'Asanda');
    $thandi = app(Farmers::class)->add($this->naledi, $this->at['ward'], ['name' => 'Thandi Nkosi', 'phone' => '+27820000001', 'farms' => ['eggs']]);
    app(Rounds::class)->visit(person('field-officer', $this->at['ward']), $thandi, ['state' => 'help', 'about' => [], 'note' => 'Thandi is sick'], now());
    $this->actingAs($ceo)->get("/hq/wards/{$this->at['ward']->id}/farms")->assertInertia(fn (Page $page) => $page->component('wards/Farms')->where('farms.0.number', $thandi->number))->assertDontSee('Thandi');
    $this->get("/hq/farms/{$thandi->id}")->assertInertia(fn (Page $page) => $page->component('wards/Farm')->where('farm.name', null)->where('parts.visits.0.state', 'help')->where('parts.visits.0.note', null))->assertDontSee('Thandi');
    $this->post("/hq/farms/{$thandi->id}/name", ['why' => ''])->assertSessionHasErrors(['why' => 'Write why you need the name.']);
    $this->post("/hq/farms/{$thandi->id}/name", ['why' => 'The minister visits her farm'])->assertSessionHasNoErrors();
    $this->get("/hq/farms/{$thandi->id}")->assertInertia(fn (Page $page) => $page->where('farm.name', 'Thandi Nkosi'));
    expect(HistoryEntry::where('action', 'farmer.name-seen')->sole())->reason->toBe('The minister visits her farm')->subject_name->toBe($thandi->number);
    $this->travel(2)->hours();
    $this->get("/hq/farms/{$thandi->id}")->assertInertia(fn (Page $page) => $page->where('farm.name', null));
    $this->actingAs($this->zodwa)->get("/hq/farms/{$thandi->id}")->assertRedirect("/hq/farmers/{$thandi->id}");
    $this->actingAs(person('finance-manager'))->get("/hq/farms/{$thandi->id}")->assertForbidden();
    $this->actingAs(person('national-executive', $this->at['otherRegion']))->get("/hq/farms/{$thandi->id}")->assertNotFound();
    expect(app(Settings::class)->get('reports.since'))->toBeNull();
});
