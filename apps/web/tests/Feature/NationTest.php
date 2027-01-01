<?php

use App\Platform\Field\Produce;
use App\Platform\History\HistoryEntry;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use App\Platform\People\Roles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Crops;
use Modules\Dashboards\CountWard;
use Modules\Dashboards\Measures;
use Modules\Dashboards\Plan;
use Modules\Visits\Task;
use Modules\Weighing\CountWeights;

beforeEach(function (): void {
    $this->travelTo('2027-01-15 10:00');
    foreach (['training', 'crops', 'livestock', 'weighing', 'visits', 'dashboards'] as $module) {
        app(ModuleManager::class)->switch($module, true);
    }
    $this->at = places();
    $this->nation = Area::nation();
    $this->ceo = person('group-ceo', null, 'Zodwa');
    $this->ayanda = person('national-executive', null, 'Ayanda');
    app(Crops\StartContent::class)->add();
    Crops\Crop::query()->update(['published_at' => now()]);
    $this->spinach = Crops\Crop::where('key', 'spinach')->value('id');
    counted('ward', ['farmers' => 100, 'visited' => 90, 'asked' => 100, 'alarms' => 1]);
    counted('otherWard', ['farmers' => 10, 'visited' => 1, 'asked' => 2]);
    counted('farWard', ['farmers' => 50, 'visited' => 45, 'asked' => 50]);
});

/** @param array<string, int> $numbers */
function counted(string $at, array $numbers): void
{
    $ward = test()->at[$at];
    [$state, $score] = Measures::judge($numbers);
    DB::table('ward_state')->insert(['area_id' => $ward->id, 'area_path' => $ward->path, 'state' => $state, 'score' => $score, 'numbers' => json_encode($numbers), 'counted_at' => now()]);
}

function brought(string $at, string $day, float $kg): void
{
    $ward = test()->at[$at];
    DB::table('ward_weights')->insert(['area_id' => $ward->id, 'day' => $day, 'area_path' => $ward->path, 'product' => 'crop:'.test()->spinach, 'name' => 'Spinach', 'picture' => 'spinach', 'unit' => 'kg', 'good' => $kg, 'refused' => 5, 'waiting' => 0, 'slips' => 1]);
    CountWeights::month($ward->id, $day);
}

function wanted(float $amount, ?Area $area = null, string $from = '2026-12', string $to = '2027-03', bool $share = false): array
{
    return ['/hq/goals/plans/'.($area ?? test()->nation)->id, ['product' => 'crop:'.test()->spinach, 'from' => $from, 'to' => $to, 'amount' => $amount, 'share' => $share]];
}

it('starts everybody at the widest area that is theirs', function (): void {
    $this->actingAs($this->ceo)->get('/hq/today')->assertRedirect("/hq/today/{$this->nation->id}");
    $this->actingAs(person('provincial-manager', $this->at['province']))->get('/hq/today')->assertRedirect("/hq/today/{$this->at['province']->id}");
    $this->get("/hq/today/{$this->nation->id}")->assertNotFound();
    $this->get("/hq/today/{$this->at['ward']->id}")->assertRedirect("/hq/wards/{$this->at['ward']->id}");
    $this->actingAs(person('ward-manager', $this->at['ward']))->get('/hq/today')->assertRedirect("/hq/wards/{$this->at['ward']->id}");
    $this->actingAs(person('field-officer', $this->at['ward']))->get('/hq/today')->assertForbidden();
});

it('adds up the wards on each level, in parts of a hundred', function (): void {
    $this->actingAs($this->ceo)->get("/hq/today/{$this->nation->id}")->assertInertia(fn (Page $page) => $page->component('wards/Today')
        ->where('numbers.farmers', 160)->where('numbers.wards', 3)->missing('numbers.trained')->where('values.0', ['key' => 'visits', 'value' => 85, 'state' => 'good', 'before' => null])
        // No module said anything about training, so there is no zero.
        ->where('values.2.value', null)->has('children', 1)->where('children.0.name', 'KwaZulu-Natal')->where('children.0.wards', 3)
        ->where('lead', 'Many animals die in Ward 12.')->where('line', [])->where('can', ['jobs' => true, 'goals' => false]));
    $this->get("/hq/today/{$this->at['region']->id}")->assertInertia(fn (Page $page) => $page->where('numbers.farmers', 110)->has('children', 2)
        ->where('children', fn ($all) => $all->pluck('state', 'name')->all() === ['Ward 31' => 'bad', 'Ward 12' => 'bad'])->where('line', fn ($line) => $line->pluck('name')->all() === ['South Africa', 'KwaZulu-Natal']));
    $this->get("/hq/today/{$this->at['otherRegion']->id}")->assertInertia(fn (Page $page) => $page->where('lead', 'All is well in Region 8.')->where('points', []));
});

it('says if the season reaches the plan: what came and what still comes', function (): void {
    brought('ward', '2026-12-10', 300);
    brought('ward', '2027-01-10', 200);
    brought('ward', '2026-11-30', 999); // before the plan
    foreach (['2027-01-11' => 77, '2027-01-18' => 100, '2027-02-01' => 50, '2027-04-05' => 999] as $week => $kg) {
        DB::table('ward_harvest')->insert(['area_id' => $this->at['ward']->id, 'area_path' => $this->at['ward']->path, 'crop_id' => $this->spinach, 'week' => $week, 'kg' => $kg, 'farmers' => 1]);
    }
    $this->actingAs($this->ayanda)->post(...wanted(1000))->assertSessionHasNoErrors();
    $this->get("/hq/today/{$this->nation->id}")->assertInertia(fn (Page $page) => $page->where('plans.0.came', 500)->where('plans.0.comes', 150)->where('plans.0.part', 65)->where('plans.0.state', 'bad')
        ->where('points.1.title', 'Spinach will reach 65% of the plan.')->where('ahead.products.0.weeks.0', 100)->where('can.goals', true));
    // A plan that ends after the last week we can see is not called late.
    Plan::query()->delete();
    $this->post(...wanted(1000, to: '2027-12'))->assertSessionHasNoErrors();
    $this->get("/hq/today/{$this->nation->id}")->assertInertia(fn (Page $page) => $page->where('plans.0.blind', true)->has('points', 1));
});

it('shares a plan among the areas below by how many farmers they have', function (): void {
    $this->actingAs($this->ayanda)->post(...wanted(1001, $this->at['province'], share: true))->assertSessionHasNoErrors();
    $of = fn (string $at) => (float) Plan::where('area_id', $this->at[$at]->id)->value('amount');
    expect($of('region') + $of('otherRegion'))->toBe(1001.0)->and($of('otherRegion'))->toBe(312.0);
    $this->post(...wanted(2000, $this->at['province']))->assertSessionHasNoErrors();
    expect($of('province'))->toBe(2000.0)->and(Plan::count())->toBe(3);
    $this->post(...wanted(5, $this->at['province'], '2027-02', '2027-05'))->assertSessionHasErrors(['from' => 'There is a plan from December 2026 to March 2027 already. Erase it first.']);
    $this->post(...wanted(5, $this->at['region'], '2026-10', '2026-11'))->assertSessionHasErrors(['to' => 'These months are over.']);
    $this->post(...wanted(5, $this->at['region'], '2027-05', '2027-02'))->assertSessionHasErrors(['to' => 'The last month stands before the first one.']);
    $this->post(...wanted(5, $this->at['ward']))->assertNotFound();
    $this->delete('/hq/goals/plans/'.Plan::where('area_id', $this->at['region']->id)->value('id'))->assertSessionHasNoErrors();
    expect(Plan::count())->toBe(2)->and(HistoryEntry::where('subject_type', 'plan')->pluck('action')->all())->toBe(['plan.set', 'plan.set', 'plan.erased']);
});

it('lets the customer set the goals, with a reason, and judges the wards again', function (): void {
    Queue::fake();
    $goals = [...Measures::goals(), 'visits' => 50];
    $this->actingAs($this->ayanda)->put('/hq/goals', ['goals' => $goals])->assertSessionHasErrors(['why' => 'Write why, in a few words.']);
    $this->put('/hq/goals', ['goals' => Measures::goals(), 'why' => 'x'])->assertSessionHasErrors(['why' => 'Nothing was changed.']);
    $this->put('/hq/goals', ['goals' => [...$goals, 'visits' => 5], 'why' => 'x'])->assertSessionHasErrors('goals.visits');
    $this->put('/hq/goals', ['goals' => $goals, 'why' => 'Fewer officers this season'])->assertSessionHasNoErrors();
    Queue::assertPushed(CountWard::class);
    expect(Measures::goals()['visits'])->toBe(50)->and(Measures::of(['farmers' => 100, 'visited' => 55])['visits']['state'])->toBe('good');
    $entry = HistoryEntry::where('action', 'goals.changed')->sole();
    expect($entry->before)->toBe(['Visited in 30 days' => 80])->and($entry->after)->toBe(['Visited in 30 days' => 50])->and($entry->reason)->toBe('Fewer officers this season');
    $this->get('/hq/goals')->assertInertia(fn (Page $page) => $page->component('wards/Goals')->where('nation', true)->has('history', 1)->where('measures.0.goal', 50)->has('products', count(app(Produce::class)->all())));

    // Who is measured never sets the goal.
    $this->actingAs(person('ward-manager', $this->at['ward']))->get('/hq/goals')->assertForbidden();
    $this->actingAs($this->ceo)->put('/hq/goals', ['goals' => $goals, 'why' => 'x'])->assertForbidden();
    expect(Roles::clash(['farmers.write', 'goals.manage']))->not->toBeNull();
});

it('sends a question down the line, and wants an answer', function (): void {
    $themba = person('regional-manager', $this->at['region'], 'Themba');
    $url = "/hq/jobs/ward/{$this->at['region']->id}";
    $this->actingAs($this->ceo)->getJson("{$url}?search=tha")->assertJsonPath('team.0.name', 'Themba')->assertJsonPath('farmers', [])->assertJsonPath('farmers_too', false);
    $this->post($url, ['kind' => 'question', 'for' => $themba->id, 'due' => '2027-01-18'])->assertSessionHasErrors(['words' => 'Write what should be done.']);
    $this->post($url, ['kind' => 'question', 'words' => 'Why are so few farms visited?', 'for' => $themba->id, 'due' => '2027-01-18'])->assertSessionHasNoErrors();
    $task = Task::sole();
    $this->actingAs($themba)->post("/hq/jobs/{$task->id}/done")->assertSessionHasErrors(['answer' => 'Write the answer.']);
    $this->post("/hq/jobs/{$task->id}/done", ['answer' => 'Two officers are ill'])->assertSessionHasNoErrors();
    $this->actingAs($this->ceo)->get('/hq/jobs?show=done')->assertInertia(fn (Page $page) => $page->where('jobs.0.answer', 'Two officers are ill')->where('jobs.0.ward', 'Region 7'));
    // The auditor looks and never asks for work.
    $this->actingAs(person('internal-auditor'))->post($url, [])->assertForbidden();
});

it('prints one sheet and shows a wall, without the name of any farmer', function (): void {
    foreach (['report' => 'wards/Report', 'wall' => 'wards/Wall'] as $path => $component) {
        $this->actingAs($this->ceo)->get("/hq/today/{$this->nation->id}/{$path}")->assertInertia(fn (Page $page) => $page->component($component)->where('numbers.farmers', 160));
        $this->get("/hq/today/{$this->at['ward']->id}/{$path}")->assertNotFound();
    }
});
