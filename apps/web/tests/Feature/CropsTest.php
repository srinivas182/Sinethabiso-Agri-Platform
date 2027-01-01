<?php

use App\Platform\History\HistoryEntry;
use App\Platform\Modules\ModuleManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Crops\CountHarvest;
use Modules\Crops\Crop;
use Modules\Crops\Farm;
use Modules\Crops\Growth;
use Modules\Crops\Planting;
use Modules\Crops\Plot;
use Modules\Crops\Problem;
use Modules\Crops\StartContent;
use Modules\Farmers\Farmer;
use Modules\Farmers\Farmers;
use Modules\Farmers\Purpose;

beforeEach(function (): void {
    Storage::fake();
    $this->travelTo('2027-01-15 10:00');
    app(ModuleManager::class)->switch('crops', true);
    $this->at = places();
    $this->sipho = person('field-officer', $this->at['ward'], 'Sipho');
    $this->sipho->update(['phone' => '+27820000002']);
    $this->admin = person('programme-administrator', null, 'Sibusiso');
    app(StartContent::class)->add();
    Crop::query()->update(['published_at' => now()]);
    $this->thandi = grower('Thandi', ['phone' => '+27821234567']);
});

/** @param array<string, mixed> $more */
function grower(string $name, array $more = [], string $at = 'ward'): Farmer
{
    return app(Farmers::class)->add(test()->sipho, test()->at[$at], ['name' => $name, 'farms' => ['vegetables'], ...$more]);
}

function crop(string $key): Crop
{
    return Crop::where('key', $key)->sole();
}

function grows(string $crop = 'spinach', string $day = '2026-12-01', ?int $plants = 100, ?Farmer $farmer = null): Planting
{
    return app(Farm::class)->plant(test()->sipho, $farmer ?? test()->thandi, crop($crop), ['planted_on' => $day, 'plants' => $plants])->load(['crop', 'farmer']);
}

/** A square of 100 by 100 metres near Newcastle. */
const SQUARE = [[-27.75, 29.93], [-27.75, 29.931015], [-27.749102, 29.931015], [-27.749102, 29.93]];

it('knows when a crop and a tree give their harvest', function (): void {
    $day = fn (string $text) => Carbon::parse($text);
    $window = fn (string $crop, string $planted, string $today) => array_map(fn (Carbon $one) => $one->toDateString(), Growth::window(crop($crop), $day($planted), $day($today)));
    expect($window('spinach', '2026-12-01', '2027-01-15'))->toBe(['2027-01-30', '2027-04-23'])
        // Peaches give over the new year: in January it is the season of last November.
        ->and($window('peach', '2018-08-01', '2027-01-15'))->toBe(['2026-11-01', '2027-01-31'])
        ->and($window('peach', '2018-08-01', '2027-02-01'))->toBe(['2027-11-01', '2028-01-31'])
        ->and($window('orange', '2018-08-01', '2027-01-15'))->toBe(['2027-06-01', '2027-08-31']);
    $kg = fn (string $planted, int $lost = 0) => Growth::expected(crop('peach'), 10, $lost, $day($planted), $day('2027-11-01'));
    expect($kg('2026-08-01'))->toBe(0.0)->and($kg('2024-08-01'))->toBe(125.0)->and($kg('2015-08-01'))->toBe(250.0)->and($kg('2015-08-01', 20))->toBe(200.0);
    expect(Growth::weeks(120, $day('2027-01-30'), $day('2027-02-19'), $day('2027-01-15')))->toBe(['2027-01-25' => 30.0, '2027-02-01' => 30.0, '2027-02-08' => 30.0, '2027-02-15' => 30.0])
        ->and(Growth::weeks(120, $day('2026-10-01'), $day('2026-12-01'), $day('2027-01-15')))->toBe([]);
});

it('measures land from its corners, and keeps the corners only with a yes', function (): void {
    expect(Plot::size(SQUARE))->toBeBetween(9900, 10100)->and(Plot::size([[0, 0], [0, 1]]))->toBe(0);
    $url = "/hq/farmers/{$this->thandi->id}/plots";
    $this->actingAs($this->sipho)->post($url, ['name' => 'By the river', 'shape' => SQUARE])->assertSessionHasNoErrors();
    expect(Plot::sole())->shape->toBeNull()->m2->toBeGreaterThan(9900);

    app(Farmers::class)->answer($this->sipho, $this->thandi, Purpose::Place, true);
    $this->post($url, ['name' => 'Behind the house', 'shape' => SQUARE]);
    expect(Plot::where('name', 'Behind the house')->sole()->shape)->toHaveCount(4);
    app(Farmers::class)->answer($this->sipho, $this->thandi->refresh(), Purpose::Place, false);
    expect(Plot::whereNotNull('shape')->count())->toBe(0)->and(Plot::count())->toBe(2);
});

it('plants, cares, picks and finishes, and the history never holds the name', function (): void {
    $this->actingAs($this->sipho);
    $this->post("/hq/farmers/{$this->thandi->id}/plantings", ['crop' => crop('spinach')->id, 'day' => '2026-11-01', 'plants' => 200])->assertSessionHasNoErrors();
    $planting = Planting::sole();
    $this->post("/hq/plantings/{$planting->id}/care", ['kind' => 'water', 'day' => '2027-01-15'])->assertSessionHasNoErrors();
    $this->post("/hq/plantings/{$planting->id}/harvest", ['kg' => 12.5, 'day' => '2027-01-15'])->assertSessionHasNoErrors();
    $this->get("/hq/farmers/{$this->thandi->id}/farm")->assertInertia(fn (Page $page) => $page->component('crops/Farm')
        ->where('farm.plantings.0.kg', 12.5)->where('farm.plantings.0.expected', 200)->where('farm.plantings.0.diary', fn ($diary) => $diary->pluck('kind')->sort()->values()->all() === ['harvest', 'water']));
    $this->post("/hq/plantings/{$planting->id}/end", ['reason' => 'finished']);
    expect($planting->refresh()->ended_on)->not->toBeNull()->and(HistoryEntry::where('subject_id', $this->thandi->id)->pluck('subject_name')->unique()->all())->toBe([$this->thandi->number]);
});

it('explains what is wrong', function (): void {
    $planting = grows();
    $this->actingAs($this->sipho)->post("/hq/farmers/{$this->thandi->id}/plantings", ['crop' => crop('spinach')->id, 'day' => '2027-03-01'])->assertSessionHasErrors(['day' => 'Choose a day that is not in the future.']);
    $this->post("/hq/plantings/{$planting->id}/care", ['kind' => 'spray', 'day' => '2027-01-15'])->assertSessionHasErrors(['spray', 'wait']);
    $this->post("/hq/plantings/{$planting->id}/harvest", ['kg' => 0, 'day' => '2027-01-15'])->assertSessionHasErrors('kg');
    crop('maize')->update(['published_at' => null]);
    $this->post("/hq/farmers/{$this->thandi->id}/plantings", ['crop' => crop('maize')->id, 'day' => '2027-01-15'])->assertSessionHasErrors('crop');
});

it('counts the waiting days after a spray, and tells the office when somebody picked too early', function (): void {
    $planting = grows();
    $this->actingAs($this->sipho);
    $this->post("/hq/plantings/{$planting->id}/care", ['kind' => 'spray', 'day' => '2027-01-14', 'spray' => 'Green bottle', 'wait' => 7])->assertSessionHas('notice', 'Saved. Do not pick before 21 January');
    // A spray with a short wait does not end the long one.
    $this->post("/hq/plantings/{$planting->id}/care", ['kind' => 'spray', 'day' => '2027-01-15', 'spray' => 'Soap', 'wait' => 0]);
    expect($planting->refresh()->safe_on->toDateString())->toBe('2027-01-21');
    $this->post("/hq/plantings/{$planting->id}/harvest", ['kg' => 5, 'day' => '2027-01-15'])->assertSessionHas('notice', fn (string $text) => str_contains($text, 'do not eat or sell'));
    expect(Problem::sole()->kind)->toBe('too-early');
    $this->travelTo('2027-01-21 08:00');
    $this->post("/hq/plantings/{$planting->id}/harvest", ['kg' => 5, 'day' => '2027-01-21'])->assertSessionHas('notice', 'The harvest is saved');
    expect(Problem::count())->toBe(1);
});

it('starts a new season for a tree and keeps the whole diary', function (): void {
    $trees = grows('peach', '2018-08-01', 10);
    $farm = app(Farm::class);
    $farm->harvest($this->sipho, $trees, 40, today());
    expect($farm->small($trees->refresh())['kg'])->toBe(40.0);
    $this->travelTo('2027-11-20');
    expect($farm->small($trees->refresh())['kg'])->toBe(0.0);
    $farm->harvest($this->sipho, $trees, 15, today());
    expect($farm->small($trees->refresh())['kg'])->toBe(15.0)->and(DB::table('crop_diary')->sum('kg'))->toEqual(55);
});

it('counts the harvest that comes by ward and week', function (): void {
    grows('spinach', '2026-12-01', 120);
    grows('spinach', '2026-12-01', 60, grower('Nomsa'));
    grows('spinach', '2026-12-01', null, grower('Nobody counted'));
    $gone = grower('Gone');
    grows('spinach', '2026-12-01', 600, $gone);
    app(Farmers::class)->leave($gone, true, null);
    app(CountHarvest::class)->count($this->at['ward']);
    $rows = DB::table('ward_harvest')->orderBy('week')->get();
    // 180 kg over the 13 weeks that it touches.
    expect($rows)->toHaveCount(13)->and($rows[0]->week)->toBe('2027-01-25')->and(round($rows->sum('kg')))->toEqual(179.0)->and($rows[0]->farmers)->toBe(2);

    $this->actingAs(person('ward-manager', $this->at['ward']))->get('/hq/crops')->assertInertia(fn (Page $page) => $page->component('crops/Harvest')->has('weeks', 8)
        ->where('weeks.0.kg', 0)->where('weeks.2.kg', 13.8)->where('crops.0.name', 'Spinach')->where('wards.0.name', 'Ward 12'));
    $this->actingAs(person('ward-manager', $this->at['farWard']))->get('/hq/crops')->assertInertia(fn (Page $page) => $page->has('crops', 0));
});

it('brings a problem to the office and the answer back to the farmer', function (): void {
    $planting = grows();
    $user = $this->thandi->refresh()->user;
    $this->actingAs($user)->get('/my/farm')->assertInertia(fn (Page $page) => $page->component('crops/Mine')->has('plantings', 1)->where('plantings.0.name', 'Spinach'));
    $photo = realFile('leaf.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAIAAAACUFjqAAAAEklEQVR4nGP4z8CAB+GTG8HSALfKY52fTcuYAAAAAElFTkSuQmCC'));
    $this->post("/my/farm/{$planting->id}/problem", ['kind' => 'worms', 'photo' => $photo])->assertSessionHasNoErrors();
    $problem = Problem::sole();
    $this->get("/hq/crops/problems/{$problem->id}/photo")->assertOk();
    $this->get('/hq/crops/problems')->assertForbidden();
    $this->post("/my/farm/{$planting->id}/harvest", ['kg' => 3])->assertSessionHasNoErrors();

    $this->actingAs(person('field-officer', $this->at['farWard']))->get('/hq/crops/problems')->assertInertia(fn (Page $page) => $page->has('problems', 0));
    $this->post("/hq/crops/problems/{$problem->id}/answer", ['answer' => 'x', 'solved' => true])->assertNotFound();
    $this->actingAs($this->sipho)->get('/hq/crops/problems')->assertInertia(fn (Page $page) => $page->where('problems.0.farmer.name', 'Thandi'));
    $this->post("/hq/crops/problems/{$problem->id}/answer", ['answer' => 'Take the worms off by hand.', 'solved' => false])->assertSessionHasNoErrors();
    $this->actingAs($user)->get('/my/farm')->assertInertia(fn (Page $page) => $page->where('plantings.0.problems.0.answer', 'Take the worms off by hand.'));
    $other = grows(farmer: grower('Nomsa'));
    $this->post("/my/farm/{$other->id}/harvest", ['kg' => 3])->assertNotFound();
});

it('lets only the right person set growing times and sprays, with a name', function (): void {
    $this->actingAs($this->sipho)->get('/hq/crops/list')->assertForbidden();
    $this->actingAs($this->admin)->get('/hq/crops/list')->assertInertia(fn (Page $page) => $page->has('crops', 12)->has('sprays', 0));
    $form = ['picture' => 'beans', 'name' => ['en' => 'Sugar beans'], 'farm' => 'vegetables', 'kind' => 'crop', 'days' => 90, 'weeks' => 2, 'kgPerPlant' => 0.05, 'months' => [11, 12]];
    $this->post('/hq/crops/list', $form)->assertSessionHasNoErrors();
    $this->post('/hq/crops/list', [...$form, 'days' => null])->assertSessionHasErrors('days');
    $this->post('/hq/crops/list', [...$form, 'kind' => 'tree', 'harvestMonths' => [], 'fullAfterYears' => 4])->assertSessionHasErrors('harvestMonths');
    $beans = Crop::whereNull('key')->sole();
    $this->put("/hq/crops/list/{$beans->id}/open", ['open' => true])->assertSessionHasErrors('checkedBy');
    $this->put("/hq/crops/list/{$beans->id}/open", ['open' => true, 'checkedBy' => 'Dr Mokoena'])->assertSessionHasNoErrors();
    $this->post('/hq/crops/sprays', ['name' => 'Green bottle', 'wait' => 7])->assertSessionHasNoErrors();
    $this->post('/hq/crops/sprays', ['name' => 'Green bottle', 'wait' => 14]);
    expect(DB::table('sprays')->sole()->wait_days)->toBe(14);
});

it('moves the farm of a double', function (): void {
    $double = grower('Thandi N');
    $planting = grows(farmer: $double);
    app(Farm::class)->harvest($this->sipho, $planting, 4, today());
    app(Farmers::class)->merge($this->thandi, $double);
    expect($planting->refresh()->farmer_id)->toBe($this->thandi->id)->and(DB::table('crop_diary')->sole()->farmer_id)->toBe($this->thandi->id);
});

it('does the work of a phone once, in order, with a photo at the end', function (): void {
    app(ModuleManager::class)->switch('field-app', true);
    $token = signInPhone();
    [$plot, $planting, $problem] = [(string) Str::uuid7(), (string) Str::uuid7(), (string) Str::uuid7()];
    $f = ['farmer' => $this->thandi->id];
    $work = [
        piece('plot.add', [...$f, 'id' => $plot, 'name' => 'River', 'm2' => 400]),
        piece('planting.add', [...$f, 'id' => $planting, 'plot' => $plot, 'crop' => crop('cabbage')->id, 'day' => '2026-12-10', 'plants' => 80]),
        piece('crop.care', [...$f, 'planting' => $planting, 'kind' => 'spray', 'day' => '2027-01-15', 'spray' => 'Green bottle', 'wait' => 7]),
        piece('crop.harvest', [...$f, 'planting' => $planting, 'kg' => 2, 'day' => '2027-01-15']),
        piece('crop.problem', [...$f, 'id' => $problem, 'planting' => $planting, 'kind' => 'spots']),
    ];
    expect(array_column(sendWork($token, ...$work), 'status'))->toBe(array_fill(0, 5, 'done'));
    sendWork($token, ...$work);
    expect(DB::table('crop_diary')->count())->toBe(2)->and(Problem::count())->toBe(2);

    $image = 'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAIAAAACUFjqAAAAEklEQVR4nGP4z8CAB+GTG8HSALfKY52fTcuYAAAAAElFTkSuQmCC';
    $this->withToken($token)->postJson('/api/v1/photos', ['id' => (string) Str::uuid7(), ...$f, 'image' => $image, 'about' => "problem:{$problem}"])->assertJsonPath('status', 'done');
    $this->postJson('/api/v1/photos', ['id' => (string) Str::uuid7(), ...$f, 'image' => $image, 'about' => 'problem:'.Str::uuid7()])->assertJsonPath('status', 'refused');
    expect(Problem::find($problem)->photo_path)->toStartWith('problems/');

    $this->getJson('/api/v1/sync')->assertJsonPath('farmers.0.farm.plantings.0.safe', '2027-01-22')->assertJsonPath('farmers.0.farm.plots.0.name', 'River')->assertJsonCount(12, 'news.crops.value.crops');
    $far = grower('Far', at: 'farWard');
    expect(sendWork($token, piece('plot.add', ['farmer' => $far->id, 'id' => (string) Str::uuid7(), 'name' => 'X']), piece('crop.harvest', [...$f, 'planting' => (string) Str::uuid7(), 'kg' => 1, 'day' => '2027-01-15'])))
        ->sequence(fn ($one) => $one->status->toBe('refused'), fn ($one) => $one->message->toBe('This planting is not there any more.'));
});
