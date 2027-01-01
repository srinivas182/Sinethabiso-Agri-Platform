<?php

use App\Platform\Field\FieldParts;
use App\Platform\History\HistoryEntry;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Crops\Crop;
use Modules\Nursery\Batch;
use Modules\Nursery\Growing;
use Modules\Nursery\Jobs;
use Modules\Nursery\Plan;
use Modules\Nursery\StartContent;
use Modules\Nursery\Warnings;
use Modules\Nursery\Way;
use Modules\Nursery\Wrong;

beforeEach(function (): void {
    $this->travelTo('2027-02-10 09:00');
    app(ModuleManager::class)->switch('crops', true);
    app(ModuleManager::class)->switch('nursery', true);
    $this->at = places();
    $this->boss = person('nursery-manager', $this->at['region'], 'Lindiwe');
    $this->mpho = person('nursery-worker', $this->at['region'], 'Mpho');
    $this->kabelo = person('seedling-quality-officer', $this->at['region'], 'Kabelo');
    app(Modules\Crops\StartContent::class)->add();
    Crop::query()->update(['published_at' => now()]);
    app(StartContent::class)->add();
    Way::query()->update(['published_at' => now(), 'checked_by' => 'Test']);
    $this->spinach = Crop::where('key', 'spinach')->sole();
    $this->growing = app(Growing::class);
    $this->nursery = $this->growing->addNursery($this->boss, $this->at['region'], 'River nursery');
    $this->tunnel = $this->growing->addPlace($this->boss, $this->nursery, ['name' => 'Tunnel 1', 'kind' => 'tunnel', 'trays' => 100]);
    $this->shade = $this->growing->addPlace($this->boss, $this->nursery, ['name' => 'Shade', 'kind' => 'shade']);
    $this->lot = $this->growing->addLot($this->boss, $this->nursery, ['crop_id' => $this->spinach->id, 'number' => 'SP-77', 'seeds' => 10000, 'percent' => 90]);
});

/** Sown so many days ago. */
function sown(int $days = 0, int $trays = 10, ?string $crop = null): Batch
{
    $test = test();
    $batch = $test->growing->plan($test->boss, $test->nursery, $crop === null ? $test->spinach : Crop::where('key', $crop)->sole(), ['trays' => $trays, 'day' => today()->subDays($days)->toDateString()]);

    return $test->growing->sow($test->mpho, $batch, ['lot' => $test->lot->id, 'place' => $test->tunnel->id, 'trays' => $trays], today()->subDays($days));
}

it('finds the jobs of the day, the same as the phone does', function (): void {
    $file = json_decode((string) file_get_contents(base_path('tests/Fixtures/nursery-jobs.json')), true);
    expect(array_map(fn (array $one): array => [$one['kind'], $one['place'], $one['batch'], $one['late']], Jobs::of($file['batches'], $file['places'], Carbon::parse($file['day']))))->toBe($file['jobs']);
});

it('counts back from the week of the farmers to the day of sowing', function (): void {
    $way = ['cells' => 200, 'sprout_percent' => 80, 'ready_days' => 35];
    $plan = Plan::match([['week' => '2027-04-05', 'plants' => 5000], ['week' => '2027-04-12', 'plants' => 3000]], [['from' => '2027-04-09', 'to' => '2027-04-19', 'plants' => 6000]], $way, Carbon::parse('2027-02-10'));
    // The batch gives 5000 in the first week and 1000 in the second. 2000 are missing: 2000 / 0.8 / 0.95 = 2632 seeds, and that is 14 trays.
    expect($plan)->needed->toBe(8000)->missing->toBe(2000)->spare->toBe(0)->and($plan['weeks'][1]['there'])->toBe(1000)
        ->and($plan['sow'])->toBe([['week' => '2027-04-12', 'day' => '2027-03-08', 'late' => false, 'ready' => '2027-04-12', 'trays' => 14, 'seeds' => 2800, 'plants' => 2000]]);
    // Too late to be ready in time: then today, and it says so.
    expect(Plan::match([['week' => '2027-03-01', 'plants' => 100]], [], $way, Carbon::parse('2027-02-10'))['sow'][0])->day->toBe('2027-02-10')->late->toBeTrue()->ready->toBe('2027-03-17');
    // Sown after all: it still misses that week, and nobody is asked to sow it twice.
    expect(Plan::match([['week' => '2027-03-01', 'plants' => 100]], [['from' => '2027-03-17', 'to' => '2027-03-27', 'plants' => 152]], $way, Carbon::parse('2027-02-10')))->missing->toBe(100)->sow->toBe([])->spare->toBe(52);
    // Plants that are too old by then do not count.
    expect(Plan::match([['week' => '2027-04-26', 'plants' => 100]], [['from' => '2027-04-09', 'to' => '2027-04-19', 'plants' => 6000]], $way, Carbon::parse('2027-02-10')))->missing->toBe(100)->spare->toBe(6000);
});

it('lets a region help another one only with plants that are good in that week', function (): void {
    $way = ['cells' => 200, 'sprout_percent' => 80, 'ready_days' => 35];
    $of = fn (array $needs, array $batches): array => [['crop' => 'spinach', ...Plan::match($needs, $batches, $way, Carbon::parse('2027-02-10'))]];
    $all = ['six' => $of([], [['from' => '2027-04-01', 'to' => '2027-04-12', 'plants' => 900], ['from' => '2027-05-01', 'to' => '2027-05-12', 'plants' => 9000]]), 'seven' => $of([['week' => '2027-04-05', 'plants' => 500]], []), 'eight' => $of([['week' => '2027-04-12', 'plants' => 700]], [])];
    expect(Plan::helps($all))->toBe([['crop' => 'spinach', 'from' => 'six', 'to' => 'seven', 'week' => '2027-04-05', 'plants' => 500], ['crop' => 'spinach', 'from' => 'six', 'to' => 'eight', 'week' => '2027-04-12', 'plants' => 400]]);
});

it('plans from the needs of the wards and never with growing times that nobody checked', function (): void {
    $this->actingAs($this->boss)->post('/hq/nursery/needs', ['area' => $this->at['ward']->id, 'crop' => $this->spinach->id, 'week' => '2027-04-07', 'plants' => 4000])->assertSessionHasNoErrors();
    $this->get('/hq/nursery/plan')->assertInertia(fn (Page $page) => $page->component('nursery/Plan')->where('crops.0.missing', 4000)->where('crops.0.sow.0.trays', 27)->where('needs.0.week', '2027-04-05'));
    Way::query()->update(['published_at' => null]);
    $url = "/hq/nursery/{$this->nursery->id}/batches";
    $this->post($url, ['crop' => $this->spinach->id, 'trays' => 27, 'day' => '2027-03-01'])->assertSessionHasErrors(['work' => 'The growing times of Spinach are a draft. Somebody who knows nurseries opens them first.']);
    $way = Way::where('crop_id', $this->spinach->id)->sole();
    $this->put("/hq/nursery/ways/{$way->id}/open", ['checkedBy' => ''])->assertSessionHasErrors('checkedBy');
    $this->put("/hq/nursery/ways/{$way->id}/open", ['checkedBy' => 'Mr Dube'])->assertSessionHasNoErrors();
    $this->post($url, ['crop' => $this->spinach->id, 'trays' => 27, 'day' => '2027-03-01'])->assertSessionHasNoErrors();
    $this->get('/hq/nursery/plan')->assertInertia(fn (Page $page) => $page->where('crops.0.missing', 0)->where('crops.0.planned', 4104));
    // Another number is a draft again, and a batch in the plan keeps the numbers it started with.
    $this->put("/hq/nursery/ways/{$way->id}", [...$way->numbers(), 'ready_days' => 40])->assertSessionHasNoErrors();
    expect($way->refresh())->published_at->toBeNull()->and(Batch::sole()->way['ready_days'])->toBe(35);
    // The same week again replaces, and zero takes it away.
    $this->post('/hq/nursery/needs', ['area' => $this->at['ward']->id, 'crop' => $this->spinach->id, 'week' => '2027-04-05', 'plants' => 0]);
    expect(DB::table('seedling_needs')->count())->toBe(0);
});

it('sows from a real packet and takes the seeds out of the store', function (): void {
    $batch = $this->growing->plan($this->boss, $this->nursery, $this->spinach, ['trays' => 20, 'day' => '2027-02-10']);
    $send = fn (array $more) => $this->actingAs($this->mpho)->post('/hq/nursery/do/sow', ['of' => $batch->id, 'lot' => $this->lot->id, 'place' => $this->tunnel->id, 'trays' => 20, 'day' => '2027-02-10', ...$more]);
    $send(['trays' => 60])->assertSessionHasErrors(['work' => 'Only 10000 seeds are left. That is enough for 50 trays.']);
    $tomato = $this->growing->addLot($this->boss, $this->nursery, ['crop_id' => Crop::where('key', 'tomato')->value('id'), 'number' => 'T1', 'seeds' => 9000]);
    $send(['lot' => $tomato->id])->assertSessionHasErrors(['work' => 'Choose seed of Spinach.']);
    $old = $this->growing->addLot($this->boss, $this->nursery, ['crop_id' => $this->spinach->id, 'number' => 'OLD', 'seeds' => 9000, 'best_before' => '2027-01-01']);
    $send(['lot' => $old->id])->assertSessionHasErrors(['work' => 'This seed is too old. Look at the day on the packet.']);
    $send([])->assertSessionHasNoErrors();
    $send([])->assertSessionHasErrors(['work' => 'This was sown already.']);
    expect($this->lot->refresh()->left)->toBe(6000)->and($batch->refresh())->state->toBe('growing')->ready_on->toDateString()->toBe('2027-03-17')->and($batch->way['sprout_percent'])->toBe(90)->and($batch->counted())->toBe(3420);
    expect($batch->code)->toMatch('/^B-[2-9A-Z]{4}-[2-9A-Z]{4}$/')->and(HistoryEntry::where('action', 'batch.sown')->sole()->subject_name)->toBe($batch->code);
});

it('lets plants leave only after a second person looked', function (): void {
    $batch = sown(32);
    $good = array_fill_keys(Growing::POINTS, true);
    $check = fn (array $more = []) => $this->actingAs($this->kabelo)->post('/hq/nursery/check', ['of' => $batch->id, 'points' => $good, 'result' => 'yes', ...$more]);
    $check()->assertSessionHasErrors(['work' => 'Nobody counted these plants yet. Ask a nursery worker.']);
    $this->growing->count($this->mpho, $batch, 1700, today());
    $this->get('/hq/nursery/check')->assertInertia(fn (Page $page) => $page->component('nursery/Check')->has('batches', 1)->where('batches.0.alive', 1700));
    $check(['points' => [...$good, 'roots' => false]])->assertSessionHasErrors(['work' => 'Something is not good yet. Choose "look again" or "stop".']);
    $check(['points' => [...$good, 'roots' => false], 'result' => 'later'])->assertSessionHasErrors(['note' => 'Write why, in a few words.']);
    $check(['points' => [...$good, 'roots' => false], 'result' => 'later', 'note' => 'Roots are thin'])->assertSessionHasNoErrors();
    expect($batch->refresh()->look_on->toDateString())->toBe('2027-02-13')->and($batch->waitsForCheck())->toBeFalse();
    $check()->assertSessionHasNoErrors();
    expect($batch->refresh())->state->toBe('ready')->released_by->toBe('Kabelo');
    // Who did any job on it never lets it leave, also not with both roles.
    DB::table('nursery_diary')->where('batch_id', $batch->id)->limit(1)->update(['by_id' => $this->kabelo->id]);
    $check()->assertSessionHasErrors(['work' => 'You worked on these plants yourself. Another person checks them.']);
    $this->actingAs($this->mpho)->post('/hq/nursery/check', ['of' => $batch->id])->assertForbidden();
    expect(fn () => $this->growing->check($this->kabelo, sown(5), ['points' => $good, 'result' => 'yes']))->toThrow(Wrong::class, 'It is too early');
});

it('finds everything that grew from bad seed and stops it', function (): void {
    $batches = [sown(10), sown(30)];
    $this->actingAs($this->kabelo)->post("/hq/nursery/seed/{$this->lot->id}/close", ['bad' => true])->assertSessionHas('notice', 'Stopped. 2 batches cannot leave');
    expect($batches[0]->refresh()->state)->toBe('stopped')->and($batches[1]->refresh()->state)->toBe('stopped')->and($this->lot->refresh()->closed_at)->not->toBeNull();
    $this->get("/plants/{$batches[0]->code}")->assertInertia(fn (Page $page) => $page->component('nursery/Plants')->where('found.state', 'stopped'));
    // Without "bad" it is only the store, and that is for the manager.
    $other = $this->growing->addLot($this->boss, $this->nursery, ['crop_id' => $this->spinach->id, 'number' => 'SP-78', 'seeds' => 100]);
    $this->post("/hq/nursery/seed/{$other->id}/close")->assertNotFound();
});

it('writes down losses, sprays and water, and ends what is gone', function (): void {
    $batch = sown(12);
    $do = fn (string $about, array $more) => $this->actingAs($this->mpho)->post("/hq/nursery/do/{$about}", ['of' => $batch->id, 'day' => '2027-02-10', ...$more]);
    $do('count', ['alive' => 2001])->assertSessionHasErrors(['work' => 'You cannot have more plants than seeds. 2000 seeds were sown.']);
    $do('count', ['alive' => 1800])->assertSessionHasNoErrors();
    $do('lose', ['plants' => 300, 'reason' => 'dry'])->assertSessionHasNoErrors();
    $do('spray', ['spray' => 'Green bottle', 'wait' => 7])->assertSessionHasNoErrors();
    $do('water', ['of' => $this->tunnel->id])->assertSessionHasNoErrors();
    $do('move', ['place' => $this->shade->id])->assertSessionHasNoErrors();
    expect($batch->refresh())->alive->toBe(1500)->safe_on->toDateString()->toBe('2027-02-17')->place_id->toBe($this->shade->id)->and($this->tunnel->refresh()->watered_on->toDateString())->toBe('2027-02-10');
    $this->get("/hq/nursery/batches/{$batch->id}")->assertInertia(fn (Page $page) => $page->component('nursery/Batch')->has('diary', 5)->where('seed.number', 'SP-77'));
    $this->actingAs($this->boss)->delete("/hq/nursery/places/{$this->shade->id}")->assertSessionHasErrors(['work' => 'Plants still stand there. Move them first.']);
    $do('lose', ['plants' => 1500, 'reason' => 'sick'])->assertSessionHasNoErrors();
    expect($batch->refresh())->state->toBe('ended')->end_reason->toBe('lost');
    $do('feed', [])->assertSessionHasErrors(['work' => 'This batch is finished.']);
});

it('follows an avocado tree from seed through the graft', function (): void {
    $this->lot->update(['crop_id' => Crop::where('key', 'avocado')->value('id'), 'percent' => null]);
    $tree = sown(50, 200, 'avocado');
    expect($tree->seeds)->toBe(200)->and($tree->ready_on->toDateString())->toBe('2028-06-14');
    expect(fn () => $this->growing->step($this->mpho, $tree, 'look', 90, today()))->toThrow(Wrong::class, 'Something else comes first.');
    $this->growing->count($this->mpho, $tree, 150, today());
    $this->growing->step($this->mpho, $tree, 'graft', null, today());
    $tree = $this->growing->step($this->mpho, $tree, 'look', 120, today());
    expect($tree)->alive->toBe(120)->steps_done->toBe(['graft', 'look']);
});

it('keeps each nursery for its own people', function (): void {
    $batch = sown(12);
    $far = person('nursery-worker', $this->at['farRegion'] ?? $this->at['farWard'], 'Far');
    $this->actingAs($far)->get("/hq/nursery/batches/{$batch->id}")->assertNotFound();
    $this->post('/hq/nursery/do/feed', ['of' => $batch->id, 'day' => '2027-02-10'])->assertSessionHasErrors(['work' => 'This batch is not in your nursery any more.']);
    $this->actingAs(person('field-officer', $this->at['ward']))->get('/hq/nursery')->assertForbidden();
    $this->actingAs($this->mpho)->post('/hq/nursery/needs')->assertForbidden();
    $this->actingAs($this->mpho)->post("/hq/nursery/{$this->nursery->id}/seed")->assertForbidden();
    // The label tells what it is, and never who.
    $this->get("/plants/{$batch->code}")->assertInertia(fn (Page $page) => $page->where('found.name', 'Spinach')->where('found.state', 'growing'))->assertDontSee('Lindiwe');
    $this->get('/plants/B-AAAA-AAAA')->assertInertia(fn (Page $page) => $page->where('found', null));
});

it('works from a phone, and a second time does no harm', function (): void {
    $parts = app(FieldParts::class);
    $news = $parts->newsFor($this->mpho, [])['nursery']['value'];
    expect($news)->write->toBeTrue()->release->toBeFalse()->places->toHaveCount(2)->lots->toHaveCount(1);
    expect($parts->newsFor($this->kabelo, [])['nursery']['value'])->lots->toBe([])->release->toBeTrue();
    $batch = $this->growing->plan($this->boss, $this->nursery, $this->spinach, ['trays' => 5, 'day' => '2027-02-10']);
    $do = fn (string $kind, array $data, $who = null) => $parts->do("nursery.{$kind}", $who ?? $this->mpho, ['day' => '2027-02-10', ...$data], now());
    expect($do('sow', ['batch' => $batch->id, 'lot' => $this->lot->id, 'place' => $this->tunnel->id, 'trays' => 5]))->toBe(['status' => 'done']);
    expect($do('sow', ['batch' => $batch->id, 'lot' => $this->lot->id, 'place' => $this->tunnel->id, 'trays' => 5]))->toBe(['status' => 'refused', 'message' => 'This was sown already.']);
    expect($do('water', ['at' => $this->tunnel->id]))->toBe(['status' => 'done']);
    expect($do('count', ['batch' => $batch->id, 'alive' => 'many']))->toBe(['status' => 'refused', 'message' => 'Write how many plants you counted.']);
    expect($do('count', ['batch' => $batch->id, 'alive' => 800], $this->kabelo))->toBe(['status' => 'refused', 'message' => 'This batch is not in your nursery any more.']);
    $id = (string) Str::uuid7();
    $points = [...array_fill_keys(Growing::POINTS, true), 'leaves' => false];
    expect($do('check', ['id' => $id, 'batch' => $batch->id, 'points' => $points, 'result' => 'no', 'note' => 'Yellow'], $this->kabelo))->toBe(['status' => 'done']);
    expect($do('check', ['id' => $id, 'batch' => $batch->id, 'points' => $points, 'result' => 'no', 'note' => 'Yellow'], $this->kabelo)['message'])->toBe('This was sent before.');
    expect($parts->photoFor($this->kabelo, 'plants', $id))->not->toBeNull()->and($parts->photoFor($this->mpho, 'plants', $id))->toBeNull();
});

it('warns before seed or water is missing and before plants get old', function (): void {
    $keys = fn (): array => collect(app(Warnings::class)->find())->map(fn (array $one): string => explode(':', $one['key'])[0])->all();
    expect($keys())->toBe([]);
    $batch = sown(32);
    $this->growing->plan($this->boss, $this->nursery, $this->spinach, ['trays' => 45, 'day' => '2027-02-15']);
    expect($keys())->toBe(['dry', 'seed']);
    $this->growing->water($this->mpho, $this->tunnel, today());
    $this->travelTo('2027-02-20 09:00');
    expect($keys())->toBe(['sow', 'dry', 'check', 'seed']);
    $this->growing->count($this->mpho, $batch, 1700, today());
    $this->growing->check($this->kabelo, $batch, ['points' => array_fill_keys(Growing::POINTS, true), 'result' => 'yes']);
    $batch->refresh()->update(['old_on' => '2027-02-22']);
    expect(collect(app(Warnings::class)->find())->firstWhere('key', "old:{$this->nursery->id}")['title'])->toBe('1700 seedlings get too old in River nursery.');
});

it('shows the nation which region has too many and which has too few', function (): void {
    $this->growing->need($this->boss, $this->at['ward'], $this->spinach, '2027-03-01', 9000);
    $ceo = person('group-ceo', Area::nation(), 'Nomsa');
    $this->actingAs($ceo)->get('/hq/nursery/stock')->assertInertia(fn (Page $page) => $page->component('nursery/Stock')
        ->where('regions', fn ($all) => collect($all)->firstWhere('id', $this->at['region']->id)['crops'][0]['missing'] === 9000));
    // A ward sees the region that grows for it.
    $this->actingAs(person('ward-manager', $this->at['ward']))->get('/hq/nursery/stock')->assertInertia(fn (Page $page) => $page->has('regions', 1)->where('regions.0.id', $this->at['region']->id));
});
