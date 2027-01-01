<?php

use App\Platform\Field\Produce;
use App\Platform\History\HistoryEntry;
use App\Platform\Modules\ModuleManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Crops;
use Modules\Farmers\Farmer;
use Modules\Farmers\Farmers;
use Modules\Livestock;
use Modules\Weighing\Change;
use Modules\Weighing\CountWeights;
use Modules\Weighing\Lot;
use Modules\Weighing\Point;
use Modules\Weighing\Scale;
use Modules\Weighing\Weighing;
use Modules\Weighing\Wrong;

beforeEach(function (): void {
    Storage::fake();
    $this->travelTo('2027-01-15 10:00');
    foreach (['crops', 'livestock', 'weighing'] as $module) {
        app(ModuleManager::class)->switch($module, true);
    }
    $this->at = places();
    $this->sipho = person('field-officer', $this->at['ward'], 'Sipho');
    $this->clerk = person('weighing-clerk', $this->at['ward'], 'Bongani');
    $this->clerk->update(['phone' => '+27820000002']);
    $this->checker = person('quality-checker', $this->at['ward'], 'Busisiwe');
    $this->boss = person('ward-manager', $this->at['ward'], 'Naledi');
    app(Crops\StartContent::class)->add();
    Crops\Crop::query()->update(['published_at' => now()]);
    app(Livestock\StartContent::class)->add();
    Livestock\Kind::query()->update(['published_at' => now()]);
    $this->spinach = 'crop:'.Crops\Crop::where('key', 'spinach')->value('id');
    $this->layers = Livestock\Kind::where('key', 'layers')->sole();
    $this->thandi = seller('Thandi', ['phone' => '+27821234567']);
});

/** @param array<string, mixed> $more */
function seller(string $name, array $more = [], string $at = 'ward'): Farmer
{
    return app(Farmers::class)->add(test()->sipho, test()->at[$at], ['name' => $name, 'farms' => ['vegetables'], ...$more]);
}

/** @param list<float> $crates */
function weigh(array $crates = [12.5], float $tare = 0, ?Farmer $farmer = null, ?string $product = null, ?string $point = null): Weighing
{
    return app(Scale::class)->weigh(test()->clerk, $farmer ?? test()->thandi, ['product' => $product ?? test()->spinach, 'crates' => $crates, 'tare' => $tare, 'point' => $point], now());
}

it('weighs several crates, takes the empty ones off and gives a slip that is found by its number', function (): void {
    $this->actingAs($this->clerk)->getJson('/hq/weighing/farmers?search=than')->assertJsonPath('farmers.0.name', 'Thandi');
    $this->getJson('/hq/weighing/farmers?search='.strtolower($this->thandi->number))->assertJsonCount(1, 'farmers');
    $form = ['farmer' => $this->thandi->id, 'product' => $this->spinach, 'crates' => [12.5, 11.25, 9], 'tare' => 1.5];
    $this->post('/hq/weighing', $form)->assertSessionHasErrors(['agreed' => 'First the farmer must agree with the weight.']);
    $this->post('/hq/weighing', [...$form, 'agreed' => true, 'crates' => [12, 1]])->assertSessionHasErrors(['crates' => 'A full crate must be heavier than an empty one.']);
    $this->post('/hq/weighing', [...$form, 'agreed' => true])->assertSessionHasNoErrors()->assertRedirectContains('/hq/weighing/slips/270115-');
    $slip = Weighing::sole();
    expect($slip)->net->toBe('28.25')->by_name->toBe('Bongani')->and($slip->number)->toMatch('/^270115-[2-9A-HJ-NP-Z]{5}-[2-9A-HJ-NP-Z]{5}$/');
    $this->get("/hq/weighing/slips/{$slip->number}")->assertInertia(fn (Page $page) => $page->component('weighing/Slip')->where('slip.net', 28.25)->where('farmer.name', 'Thandi')->has('code'));
    $this->get('/hq/weighing/slips?search='.strtolower($slip->number))->assertRedirect("/hq/weighing/slips/{$slip->number}");
    $this->actingAs(person('ward-manager', $this->at['farWard']))->get("/hq/weighing/slips/{$slip->number}")->assertNotFound();
    expect(HistoryEntry::where('action', 'weight.added')->sole()->subject_name)->toBe($this->thandi->number);
});

it('counts eggs as eggs', function (): void {
    expect(weigh([30, 30, 12], 1.5, product: "eggs:{$this->layers->id}"))->net->toBe('72.00')->unit->toBe('eggs')->tare->toBe('0.00');
});

it('lets another person grade, who never sees the name', function (): void {
    $slip = weigh();
    $this->actingAs($this->checker)->get('/hq/weighing/grade')->assertInertia(fn (Page $page) => $page->component('weighing/Grade')->has('queue', 1)->where('queue.0.number', $slip->number)->missing('queue.0.farmer')->missing('queue.0.by'))->assertDontSee('Thandi');
    $url = "/hq/weighing/grade/{$slip->number}";
    $this->post($url, ['grade' => 'C'])->assertSessionHasErrors(['reason' => 'Choose why.']);
    $this->post($url, ['grade' => 'refused', 'reason' => 'rotten'])->assertSessionHasErrors(['photo' => 'Take a photo, so that the farmer sees why.']);
    $photo = realFile('leaf.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAIAAAACUFjqAAAAEklEQVR4nGP4z8CAB+GTG8HSALfKY52fTcuYAAAAAElFTkSuQmCC'));
    $this->post($url, ['grade' => 'refused', 'reason' => 'rotten', 'photo' => $photo])->assertSessionHasNoErrors();
    expect($slip->refresh())->grade->toBe('refused')->graded_by->toBe('Busisiwe')->photo_path->toStartWith('slips/');
    $this->get("/hq/weighing/slips/{$slip->number}")->assertForbidden();
    $this->actingAs($this->thandi->refresh()->user)->get("/hq/weighing/slips/{$slip->number}/photo")->assertOk();
    // Nobody grades what he weighed himself, also not with both roles.
    $both = person('weighing-clerk', $this->at['ward'], 'Both');
    $own = app(Scale::class)->weigh($both, $this->thandi, ['product' => $this->spinach, 'crates' => [5]], now());
    expect(fn () => app(Scale::class)->grade($both, $own, 'A', null))->toThrow(Wrong::class, 'You weighed this yourself');
});

it('refuses food with spray or medicine on it by itself, and no grade changes that', function (): void {
    $farm = app(Crops\Farm::class);
    $planting = $farm->plant($this->sipho, $this->thandi, Crops\Crop::where('key', 'spinach')->sole(), ['planted_on' => '2026-11-01', 'plants' => 100])->load(['crop', 'farmer']);
    expect(app(Produce::class)->of([$this->thandi->id], today())[$this->thandi->id])->toBe([$this->spinach => null]);
    $farm->care($this->sipho, $planting, 'spray', today(), ['spray' => 'Green bottle', 'wait' => 7]);
    // Finishing the planting does not wash the spray off.
    $farm->end($this->sipho, $planting->refresh()->load(['crop', 'farmer']), 'finished');
    $slip = weigh();
    expect($slip)->grade->toBe('refused')->hold_why->toBe('spray')->and($slip->hold_until->toDateString())->toBe('2027-01-22');
    expect(fn () => app(Scale::class)->grade($this->checker, $slip, 'A', null))->toThrow(Wrong::class, 'It stays refused');

    $animals = app(Livestock\Animals::class);
    $hens = $animals->add($this->sipho, $this->thandi, $this->layers, ['number' => 50, 'weeks' => 30, 'day' => today()])->load(['kind', 'farmer']);
    $animals->medicine($this->sipho, $hens, 'medicine', today(), ['medicine' => 'White bag', 'waitEggs' => 3, 'waitMeat' => 9]);
    expect(weigh([30], product: "eggs:{$this->layers->id}"))->hold_why->toBe('medicine')->hold_until->toDateString()->toBe('2027-01-18');
    $this->travelTo('2027-01-18 08:00');
    expect(weigh([30], product: "eggs:{$this->layers->id}")->grade)->toBeNull()->and(weigh([2], product: "meat:{$this->layers->id}")->grade)->toBe('refused');
});

it('changes a weight only with a reason and a second person, and keeps the old one', function (): void {
    $slip = weigh([12.5]);
    $this->actingAs($this->clerk)->post("/hq/weighing/slips/{$slip->number}/change", ['kind' => 'weight', 'now' => 10.5])->assertSessionHasErrors('why');
    $this->post("/hq/weighing/slips/{$slip->number}/change", ['kind' => 'weight', 'now' => 10.5, 'why' => 'I read the scale wrong'])->assertSessionHasNoErrors();
    $this->post("/hq/weighing/slips/{$slip->number}/change", ['kind' => 'cancel', 'why' => 'Again'])->assertSessionHasErrors('why');
    $change = Change::sole();
    expect($slip->refresh()->net)->toBe('12.50');
    $this->post("/hq/weighing/changes/{$change->id}", ['yes' => true])->assertForbidden();
    $this->actingAs($this->boss)->get('/hq/weighing')->assertInertia(fn (Page $page) => $page->where('changes.0.was', 12.5)->where('changes.0.now', 10.5));
    $this->post("/hq/weighing/changes/{$change->id}", ['yes' => false])->assertSessionHasErrors('answer');
    $this->post("/hq/weighing/changes/{$change->id}", ['yes' => true])->assertSessionHasNoErrors();
    expect($slip->refresh())->net->toBe('10.50')->first_net->toBe('12.50');
    $this->post("/hq/weighing/changes/{$change->id}", ['yes' => true])->assertSessionHasErrors('answer');

    // Who asks never decides.
    $this->post("/hq/weighing/slips/{$slip->number}/change", ['kind' => 'cancel', 'why' => 'It was weighed twice'])->assertSessionHasNoErrors();
    $mine = Change::whereNull('decided_at')->sole();
    $this->post("/hq/weighing/changes/{$mine->id}", ['yes' => true])->assertSessionHasErrors(['answer' => 'You asked for this yourself. Somebody else decides.']);
    $this->actingAs(person('ward-manager', $this->at['farWard']))->post("/hq/weighing/changes/{$mine->id}", ['yes' => true])->assertNotFound();
    $this->actingAs(person('ward-manager', $this->at['ward'], 'Second'))->post("/hq/weighing/changes/{$mine->id}", ['yes' => true]);
    expect($slip->refresh()->state())->toBe('cancelled');
});

it('lets everybody check a slip, and shows nobody whose it is', function (): void {
    $slip = weigh();
    $this->get('/slip/'.strtolower($slip->number))->assertInertia(fn (Page $page) => $page->component('weighing/Check')->where('found.net', 12.5)->where('found.state', 'waiting')->where('found.ward', 'Ward 12'))->assertDontSee('Thandi')->assertDontSee($this->thandi->number)->assertDontSee('Bongani');
    $this->get('/slip/270115-AAAAA-AAAAA')->assertInertia(fn (Page $page) => $page->where('found', null));
    $this->get('/slip/279915-AAAAA-AAAAA')->assertInertia(fn (Page $page) => $page->where('found', null));
    $this->get('/slip/nothing')->assertNotFound();
});

it('shows a farmer her slips, and lets her say that one is wrong', function (): void {
    $slip = weigh();
    $other = weigh(farmer: seller('Nomsa'));
    $this->actingAs($this->thandi->refresh()->user)->get('/my/slips')->assertInertia(fn (Page $page) => $page->component('weighing/Mine')->has('slips', 1)->where('slips.0.called', 'Spinach')->where('slips.0.asked', null));
    $this->post("/my/slips/{$slip->number}/question")->assertSessionHasNoErrors();
    $this->post("/my/slips/{$slip->number}/question")->assertSessionHasErrors('slip');
    $this->post("/my/slips/{$other->number}/question")->assertNotFound();
    $this->actingAs($this->boss)->post('/hq/weighing/changes/'.Change::sole()->id, ['yes' => true, 'answer' => 'I called you. The scale was right.'])->assertSessionHasNoErrors();
    expect($slip->refresh())->net->toBe('12.50')->and($slip->state())->toBe('waiting');
    $this->actingAs($this->thandi->user)->get('/my/slips')->assertInertia(fn (Page $page) => $page->where('slips.0.asked', ['open' => false, 'answer' => 'I called you. The scale was right.']));
});

it('loads what is good, and finds the way back to every farm', function (): void {
    $point = Point::create(['area_id' => $this->at['ward']->id, 'area_path' => $this->at['ward']->path, 'name' => 'School']);
    $good = [weigh([10], point: $point->id), weigh([20], farmer: seller('Nomsa', ['phone' => '+27821112222']), point: $point->id)];
    $bad = weigh([30], point: $point->id);
    $elsewhere = weigh([40]);
    foreach ([...$good, $elsewhere] as $one) {
        app(Scale::class)->grade($this->checker, $one, 'A', null);
    }
    app(Scale::class)->grade($this->checker, $bad, 'refused', 'rotten');
    $form = ['ward' => $this->at['ward']->id, 'point' => $point->id, 'product' => $this->spinach, 'grade' => 'A'];
    $this->actingAs($this->clerk)->get('/hq/weighing/loads')->assertInertia(fn (Page $page) => $page->has('ready', 2)->where('ready', fn ($ready) => $ready->pluck('net')->sort()->values()->all() == [30, 40]));
    $ask = app(Scale::class)->ask($this->clerk, $good[0], ['kind' => 'weight', 'now' => 11, 'why' => 'Wrong']);
    $this->post('/hq/weighing/loads', $form)->assertSessionHasErrors('load');
    app(Scale::class)->decide($this->boss, $ask, true, null);
    $this->post('/hq/weighing/loads', $form)->assertSessionHasNoErrors();
    $lot = Lot::sole();
    expect($lot)->net->toBe('31.00')->farms->toBe(2)->slips->toBe(2)->and($elsewhere->refresh()->lot)->toBeNull();
    $this->post('/hq/weighing/loads', $form)->assertSessionHasErrors(['load' => 'There is nothing to load. Was it loaded already?']);
    $this->actingAs($this->boss)->get("/hq/weighing/loads/{$lot->number}")->assertInertia(fn (Page $page) => $page->has('slips', 2)->where('slips', fn ($slips) => $slips->pluck('farmer.name')->sort()->values()->all() === ['Nomsa', 'Thandi']));
    $this->get("/slip/{$lot->number}")->assertInertia(fn (Page $page) => $page->where('found.farms', 2)->where('load', true))->assertDontSee('Nomsa');
    expect(fn () => app(Scale::class)->ask($this->clerk, $good[0]->refresh(), ['kind' => 'cancel', 'why' => 'x']))->toThrow(Wrong::class, 'left already');
});

it('adds up each day by ward, place and product', function (): void {
    $point = Point::create(['area_id' => $this->at['ward']->id, 'area_path' => $this->at['ward']->path, 'name' => 'School']);
    $this->travelTo('2027-01-13 10:00');
    weigh([100]);
    CountWeights::count($this->at['ward'], '2027-01-13');
    $this->travelTo('2027-01-15 10:00');
    app(Scale::class)->grade($this->checker, weigh([10], point: $point->id), 'B', null);
    weigh([5]);
    weigh([30], product: "eggs:{$this->layers->id}");
    weigh([7], farmer: seller('Far', at: 'farWard'));
    $this->actingAs($this->boss)->get('/hq/weighing')->assertInertia(fn (Page $page) => $page->component('weighing/Index')->has('products', 2)->where('products.0.good', 10)->where('products.0.waiting', 5)->where('queue', 3)->has('places', 2)->where('wards.0.net', 15));
    $this->get('/hq/weighing?days=7&product='.urlencode($this->spinach))->assertInertia(fn (Page $page) => $page->has('days', 7)->where('days.4.net', 100)->where('wards.0.net', 115));
    $this->post('/hq/weighing/points', ['ward' => $this->at['farWard']->id, 'name' => 'Far'])->assertNotFound();
    $this->post('/hq/weighing/points', ['ward' => $this->at['ward']->id, 'name' => 'Church'])->assertSessionHasNoErrors();
    $this->delete("/hq/weighing/points/{$point->id}")->assertSessionHasNoErrors();
    expect(Point::whereNull('closed_at')->pluck('name')->all())->toBe(['Church']);
});

it('moves the slips of a double', function (): void {
    $slip = weigh(farmer: $double = seller('Thandi N'));
    app(Farmers::class)->merge($this->thandi, $double);
    expect($slip->refresh()->farmer_id)->toBe($this->thandi->id);
});

it('takes the work of a clerk and a checker from their phones, with the numbers they made', function (): void {
    app(ModuleManager::class)->switch('field-app', true);
    $token = signInPhone();
    $number = Weighing::newNumber(today());
    $add = fn (string $number, array $more = []) => piece('weigh.add', ['number' => $number, 'farmer' => $this->thandi->id, 'product' => $this->spinach, 'crates' => [10, 12], 'tare' => 1, 'point' => null, 'agreed' => true, 'source' => 'hand', ...$more]);
    $work = [$add($number), piece('weigh.change', ['number' => $number, 'kind' => 'weight', 'now' => 19, 'why' => 'A mistake'])];
    expect(array_column(sendWork($token, ...$work), 'status'))->toBe(['done', 'done']);
    sendWork($token, ...$work);
    expect(Weighing::sole()->net)->toBe('20.00')->and(Change::count())->toBe(1);
    expect(sendWork($token, $add($number), $add('261201-AAAAA-AAAAA'), $add('270115-aaaaa-AAAA1'), $add(Weighing::newNumber(today()), ['agreed' => false]), piece('weigh.grade', ['number' => $number, 'grade' => 'A'])))->sequence(
        fn ($one) => $one->message->toBe('This slip was sent before.'), fn ($one) => $one->message->toContain('clock'), fn ($one) => $one->message->toBe('The number of this slip is wrong.'),
        fn ($one) => $one->message->toContain('agree'), fn ($one) => $one->message->toBe('This slip is not in your ward.'),
    );
    // A clerk has the farmers on the phone, and changes nothing about them.
    $this->withToken($token)->getJson('/api/v1/sync')->assertJsonPath('me.write', false)->assertJsonPath('farmers.0.slips.0.number', $number)->assertJsonPath('farmers.0.slips.0.asked', true)->assertJsonPath('news.weighing.value.weigh', true)->assertJsonPath('news.weighing.value.queue', []);

    $this->clerk->update(['phone' => null]);
    $this->checker->update(['phone' => '+27820000002']);
    $this->travel(2)->minutes();
    $token = signInPhone();
    $this->withToken($token)->getJson('/api/v1/sync')->assertJsonCount(0, 'farmers')->assertJsonPath('news.weighing.value.queue.0.number', $number)->assertDontSee('Thandi');
    expect(sendWork($token, piece('weigh.grade', ['number' => $number, 'grade' => 'C', 'reason' => 'dirty']))[0]['status'])->toBe('done');
    $image = 'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAIAAAACUFjqAAAAEklEQVR4nGP4z8CAB+GTG8HSALfKY52fTcuYAAAAAElFTkSuQmCC';
    $this->withToken($token)->postJson('/api/v1/photos', ['id' => (string) Str::uuid7(), 'farmer' => $number, 'image' => $image, 'about' => "slip:{$number}"])->assertJsonPath('status', 'done');
    expect(Weighing::sole())->grade->toBe('C')->photo_path->toStartWith('slips/')->and(DB::table('field_actions')->where('status', 'done')->count())->toBe(4);
});
