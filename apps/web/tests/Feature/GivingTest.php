<?php

use App\Platform\Field\FieldParts;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Crops;
use Modules\Distribution\Allotment;
use Modules\Distribution\CountGiving;
use Modules\Distribution\Giving;
use Modules\Distribution\Share;
use Modules\Distribution\Trip;
use Modules\Distribution\Warnings;
use Modules\Distribution\Wish;
use Modules\Distribution\Wrong;
use Modules\Farmers\Farmer;
use Modules\Farmers\Farmers;
use Modules\Farmers\Purpose;
use Modules\Messages\Message;
use Modules\Messages\Messages;
use Modules\Nursery\Batch;
use Modules\Nursery\Growing;
use Modules\Nursery\StartContent;
use Modules\Nursery\Way;

beforeEach(function (): void {
    $this->travelTo('2027-02-10 09:00');
    foreach (['crops', 'nursery', 'distribution', 'messages'] as $module) {
        app(ModuleManager::class)->switch($module, true);
    }
    app(Settings::class)->put('messages.example', true);
    $this->at = places();
    $this->boss = person('nursery-manager', $this->at['region'], 'Lindiwe');
    $this->mpho = person('nursery-worker', $this->at['region'], 'Mpho');
    $this->kabelo = person('seedling-quality-officer', $this->at['region'], 'Kabelo');
    $this->sello = person('driver', $this->at['region'], 'Sello');
    $this->sipho = person('field-officer', $this->at['ward'], 'Sipho');
    $this->naledi = person('ward-manager', $this->at['ward'], 'Naledi');
    app(Crops\StartContent::class)->add();
    Crops\Crop::query()->update(['published_at' => now()]);
    app(StartContent::class)->add();
    Way::query()->update(['published_at' => now()]);
    $this->spinach = Crops\Crop::where('key', 'spinach')->sole();
    $this->thing = "crop:{$this->spinach->id}";
    $this->growing = app(Growing::class);
    $this->giving = app(Giving::class);
    $this->nursery = $this->growing->addNursery($this->boss, $this->at['region'], 'River nursery');
    $place = $this->growing->addPlace($this->boss, $this->nursery, ['name' => 'Shade', 'kind' => 'shade']);
    $this->lot = $this->growing->addLot($this->boss, $this->nursery, ['crop_id' => $this->spinach->id, 'number' => 'SP-77', 'seeds' => 90000, 'percent' => 90]);
    $this->grow = function (int $alive, int $days = 36) use ($place): Batch {
        $batch = $this->growing->plan($this->boss, $this->nursery, $this->spinach, ['trays' => 10, 'day' => today()->subDays($days)->toDateString()]);
        $batch = $this->growing->sow($this->mpho, $batch, ['lot' => $this->lot->id, 'place' => $place->id, 'trays' => 10], today()->subDays($days));
        $this->growing->count($this->mpho, $batch, $alive, today());
        $this->growing->check($this->kabelo, $batch, ['points' => array_fill_keys(Growing::POINTS, true), 'result' => 'yes']);

        return $batch->refresh();
    };
    $this->thandi = plantFarmer('Thandi', '+27821234567');
    $this->jabu = plantFarmer('Jabu', null);
    $this->gogo = plantFarmer('Gogo', '+27821234569', 'otherWard');
});

function plantFarmer(string $name, ?string $phone, string $at = 'ward'): Farmer
{
    $farmer = app(Farmers::class)->add(test()->boss, test()->at[$at], ['name' => $name, 'farms' => ['vegetables'], ...($phone === null ? [] : ['phone' => $phone])]);
    app(Farmers::class)->answer(test()->boss, $farmer, Purpose::Messages, true, 'Yes', now());

    return $farmer->refresh();
}
function wishOf(Farmer $farmer, int $asked, string $week = '2027-02-15'): Wish
{
    return test()->giving->wish(test()->sipho, $farmer, test()->thing, $week, $asked);
}
function carTo(array $wards = ['ward'], bool $tell = false): Trip
{
    return test()->giving->plan(test()->boss, test()->nursery, ['day' => '2027-02-11', 'driver' => test()->sello->id, 'tell' => $tell, 'stops' => array_map(fn (string $one): array => ['area' => test()->at[$one]->id, 'place' => 'Clinic', 'time' => '09:30'], $wards)]);
}

it('shares fairly when there is not enough', function (): void {
    expect(Share::fair(['a' => 100, 'b' => 200], 300))->toBe(['shares' => ['a' => 100, 'b' => 200], 'most' => null]);
    // Who asked for little gets all, the others get the same. To ask for more does not help.
    expect(Share::fair(['small' => 50, 'two' => 400, 'greedy' => 9000], 650))->toBe(['shares' => ['small' => 50, 'two' => 300, 'greedy' => 300], 'most' => 300]);
    // What is left over goes to who asked first, in steps.
    expect(Share::fair([100, 100, 100], 250)['shares'])->toBe([90, 80, 80]);
    expect(Share::fair([30, 30, 30], 20)['shares'])->toBe([10, 10, 0])->and(Share::fair([2, 5, 5], 9, 1)['shares'])->toBe([2, 4, 3])->and(Share::fair([], 10)['shares'])->toBe([]);
    $asked = array_map(fn (int $n): int => 10 + $n * 37 % 500, range(1, 400));
    expect(array_sum(Share::fair($asked, 40000)['shares']))->toBeLessThanOrEqual(40000)->toBeGreaterThan(39990);
});

it('carries a wish from the farmer to the ward, the nursery, the car and the field', function (): void {
    $this->actingAs($this->sipho)->post("/hq/farmers/{$this->thandi->id}/plants", ['thing' => $this->thing, 'week' => '2027-02-17', 'asked' => 300])->assertSessionHasNoErrors();
    wishOf($this->jabu, 200);
    // The ward manager says yes, and the plan of the nursery knows it.
    $this->actingAs($this->naledi)->get('/hq/giving/wishes')->assertInertia(fn (Page $page) => $page->component('distribution/Wishes')->where('wishes.0.asked', 500)->where('wishes.0.farmers', 2)->where('wishes.0.known', 0));
    $this->post('/hq/giving/wishes', ['ward' => $this->at['ward']->id, 'thing' => $this->thing, 'week' => '2027-02-15', 'plants' => 500])->assertSessionHasNoErrors();
    expect(DB::table('seedling_needs')->sole()->plants)->toBe(500)->and(app(Warnings::class)->ward($this->naledi, $this->at['ward']))->toBe([]);

    $batch = ($this->grow)(400);
    $this->actingAs($this->boss)->get('/hq/giving')->assertInertia(fn (Page $page) => $page->component('distribution/Index')->where('look.there', 400)->where('look.asked', 500)->where('look.most', 200)->where('look.wards.0.gets', 400));
    $this->post("/hq/giving/{$this->nursery->id}/share", ['thing' => $this->thing])->assertSessionHas('notice', 'Shared with 2 farmers. Now plan the car');
    expect(Allotment::pluck('amount')->all())->toBe([200, 200])->and($this->giving->there($this->nursery, $this->thing))->toBe(0);
    $this->post("/hq/giving/{$this->nursery->id}/share", ['thing' => $this->thing])->assertSessionHasErrors(['work' => 'There is nothing to share now.']);

    $this->get('/hq/giving/trips')->assertInertia(fn (Page $page) => $page->component('distribution/Trips')->where('waits.0.farmers', 2)->where('drivers.0.name', 'Sello'));
    $this->post("/hq/giving/{$this->nursery->id}/trips", ['day' => '2027-02-11', 'driver' => $this->mpho->id, 'stops' => [['area' => $this->at['ward']->id, 'place' => 'Clinic', 'time' => '09:30']]])->assertSessionHasErrors('driver');
    $this->post("/hq/giving/{$this->nursery->id}/trips", ['day' => '2027-02-11', 'driver' => $this->sello->id, 'tell' => true, 'stops' => [['area' => $this->at['ward']->id, 'place' => 'Clinic', 'time' => '09:30']]])->assertSessionHasNoErrors();
    $trip = Trip::sole();
    $this->get("/hq/giving/trips/{$trip->id}")->assertInertia(fn (Page $page) => $page->component('distribution/Trip')->where('told.people', 1)->has('trip.stops.0.people', 2));

    // Only for who gets something at this stop, and has a phone.
    $message = Message::sole();
    expect($message->texts['en'])->toBe('Your seedlings are ready. Fetch them on Thursday 11 February, 09:30 at Clinic. Bring your farmer card.')
        ->and(app(Messages::class)->audience($message->area, [], $message->about)->pluck('name')->all())->toBe(['Thandi']);

    $one = Allotment::where('farmer_id', $this->thandi->id)->sole();
    $this->giving->give($this->sello, $one, ['got' => 190, 'broken' => 10, 'proof' => 'card']);
    expect($batch->refresh()->alive)->toBe(200)->and(Wish::find($one->wish_id)->state)->toBe('done');
    expect(fn () => $this->giving->give($this->sello, $one, ['got' => 1, 'proof' => 'card']))->toThrow(Wrong::class, 'This was handed over already.');

    $this->actingAs($this->thandi->refresh()->user)->get('/my/seedlings')->assertInertia(fn (Page $page) => $page->component('distribution/Mine')->where('plants.0.amount', 190)->where('plants.0.state', 'given'));
    $this->post("/my/seedlings/{$one->id}/planted", ['day' => '2027-02-10'])->assertSessionHasNoErrors();
    $planting = Crops\Planting::sole();
    expect($planting)->plants->toBe(190)->farmer_id->toBe($this->thandi->id)->and($one->refresh()->planting_id)->toBe($planting->id);
    $this->post("/my/seedlings/{$one->id}/died", ['plants' => 19, 'why' => 'dry'])->assertSessionHasNoErrors();
    expect($planting->refresh()->lost)->toBe(10);
    $other = Allotment::where('farmer_id', $this->jabu->id)->sole();
    $this->post("/my/seedlings/{$other->id}/died", ['plants' => 1, 'why' => 'dry'])->assertNotFound();
    // And the nursery learns from it.
    $this->actingAs($this->boss)->get("/hq/giving/batch/{$batch->id}")->assertInertia(fn (Page $page) => $page->component('distribution/Batch')->where('sum.got', 190)->where('sum.died', 19)->where('why.0.why', 'dry')->where('farms.0.name', $this->thandi->number));
});

it('brings plants back when nobody comes, and the wish waits again', function (): void {
    wishOf($this->thandi, 100);
    wishOf($this->jabu, 100);
    $batch = ($this->grow)(1000);
    $this->giving->share($this->boss, $this->nursery, $this->thing);
    $trip = carTo();
    $this->giving->give($this->sello, Allotment::where('farmer_id', $this->thandi->id)->sole(), ['got' => 100, 'proof' => 'other', 'name' => 'Her son']);
    expect($this->giving->leaveStop($this->sello, $trip->stops()->sole()))->toBe(1);
    expect($trip->refresh()->state)->toBe('done')->and($batch->refresh()->alive)->toBe(900)->and($this->giving->there($this->nursery, $this->thing))->toBe(900)
        ->and(Wish::where('farmer_id', $this->jabu->id)->sole()->state)->toBe('open')->and(Wish::where('farmer_id', $this->thandi->id)->sole()->state)->toBe('done');
    // Found again a day later, at the nursery itself.
    $this->giving->give($this->boss, Allotment::where('farmer_id', $this->jabu->id)->sole(), ['got' => 100, 'proof' => 'staff']);
    expect(Wish::where('farmer_id', $this->jabu->id)->sole()->state)->toBe('done');
});

it('takes a promise back before the car leaves, and cancels a car', function (): void {
    wishOf($this->thandi, 100);
    ($this->grow)(1000);
    $this->giving->share($this->boss, $this->nursery, $this->thing);
    expect($this->giving->undo($this->boss, $this->nursery, $this->thing))->toBe(1)->and(Wish::sole()->state)->toBe('open')->and(Allotment::count())->toBe(0);
    $this->giving->share($this->boss, $this->nursery, $this->thing);
    $trip = carTo();
    $this->giving->cancel($this->boss, $trip);
    expect(Trip::count())->toBe(0)->and(Allotment::sole()->stop_id)->toBeNull();
    $trip = carTo();
    $this->giving->load($this->sello, $trip, 'x', 100);
    expect(fn () => $this->giving->cancel($this->boss, $trip))->toThrow(Wrong::class, 'The car is on its way already.');
});

it('tells everybody who got plants from a seed that is bad', function (): void {
    wishOf($this->thandi, 100);
    wishOf($this->gogo, 100);
    $batch = ($this->grow)(100);
    $this->giving->share($this->boss, $this->nursery, $this->thing);
    carTo(['ward', 'otherWard']);
    foreach (Allotment::all() as $one) {
        $this->giving->give($this->sello, $one, ['got' => $one->amount, 'proof' => 'card']);
    }
    expect($batch->refresh())->state->toBe('ended')->end_reason->toBe('given');
    wishOf($this->jabu, 50);
    $second = ($this->grow)(300);
    $this->giving->share($this->boss, $this->nursery, $this->thing);
    $this->actingAs($this->kabelo)->post("/hq/nursery/seed/{$this->lot->id}/close", ['bad' => true])->assertSessionHas('notice', 'Stopped. 2 batches cannot leave');
    expect($batch->refresh()->stopped_at)->not->toBeNull()->and($second->refresh()->state)->toBe('stopped')->and(Allotment::where('farmer_id', $this->jabu->id)->sole()->state)->toBe('back')->and(Wish::where('farmer_id', $this->jabu->id)->sole()->state)->toBe('open');
    expect(collect(app(Warnings::class)->find())->where('kind', 'help')->pluck('title')->all())->toContain('One farmer in Ward 12 has plants that were stopped.');
    $this->actingAs($this->naledi)->get('/hq/giving/wishes')->assertInertia(fn (Page $page) => $page->has('bad', 1)->where('bad.0.name', 'Thandi'));
    $message = Message::where('about', "batch:{$batch->id}")->sole();
    expect($message->people)->toBe(2)->and($message->texts['en'])->toContain('wrong with the spinach plants');
    $this->actingAs($this->thandi->refresh()->user)->get('/my/seedlings')->assertInertia(fn (Page $page) => $page->where('plants.0.stopped', true));
});

it('moves plants to another nursery with the same story', function (): void {
    $batch = ($this->grow)(1000);
    $far = $this->growing->addNursery($this->boss, $this->at['otherRegion'], 'Hill nursery');
    expect(fn () => $this->giving->send($this->boss, $this->nursery, $far, $this->thing, 2000))->toThrow(Wrong::class, 'Only 1000 plants are free here.');
    $this->giving->send($this->boss, $this->nursery, $far, $this->thing, 600);
    $trip = $this->giving->plan($this->boss, $this->nursery, ['day' => '2027-02-11', 'driver' => $this->sello->id, 'stops' => [['nursery' => $far->id, 'place' => 'Hill nursery']]]);
    $this->giving->give($this->sello, Allotment::sole(), ['got' => 590, 'broken' => 10, 'proof' => 'other', 'name' => 'Nandi']);
    $child = Batch::where('parent_id', $batch->id)->sole();
    expect($child)->alive->toBe(590)->state->toBe('ready')->nursery_id->toBe($far->id)->seed_lot_id->toBe($this->lot->id)->and($batch->refresh()->alive)->toBe(400);
    // Stopped here is stopped there.
    $this->growing->check($this->kabelo, $batch, ['points' => [...array_fill_keys(Growing::POINTS, true), 'roots' => false], 'result' => 'no', 'note' => 'Roots are brown']);
    expect($child->refresh())->state->toBe('stopped')->and($trip->refresh()->state)->toBe('planned');
});

it('gives the driver his day, and only his', function (): void {
    wishOf($this->thandi, 100);
    ($this->grow)(1000);
    $this->giving->share($this->boss, $this->nursery, $this->thing);
    $trip = carTo();
    $parts = app(FieldParts::class);
    $news = $parts->newsFor($this->sello, [])['trips']['value'];
    expect($news[0]['stops'][0]['people'][0])->name->toBe('Thandi')->amount->toBe(100)->number->toBe($this->thandi->number);
    $other = person('driver', $this->at['region'], 'Other');
    expect($parts->newsFor($other, [])['trips']['value'])->toBe([])->and($parts->newsFor($this->mpho, [])['trips']['value'])->toBeNull();
    $do = fn (string $kind, array $data, $who = null) => $parts->do($kind, $who ?? $this->sello, ['trip' => $trip->id, ...$data], now());
    $one = Allotment::sole();
    expect($do('trip.load', ['thing' => 'B-X', 'amount' => 100]))->toBe(['status' => 'done'])->and($trip->refresh())->state->toBe('driving')->loaded->toBe(['B-X' => 100]);
    expect($do('trip.give', ['allotment' => $one->id, 'got' => 100, 'proof' => 'card'], $other)['message'])->toBe('This trip has another driver now.');
    expect($do('trip.give', ['allotment' => $one->id, 'got' => 100, 'proof' => 'sign'])['message'])->toBe('Sign again, with fewer lines.');
    expect($do('trip.give', ['allotment' => $one->id, 'got' => 100, 'proof' => 'sign', 'sign' => '<script>'])['message'])->toBe('Sign again, with fewer lines.');
    expect($do('trip.give', ['allotment' => $one->id, 'got' => 101, 'proof' => 'card'])['message'])->toBe('There were 100 for this person.');
    expect($do('trip.give', ['allotment' => $one->id, 'got' => 100, 'proof' => 'sign', 'sign' => 'M10 10L20 30L40 5']))->toBe(['status' => 'done']);
    expect($do('trip.stop', ['stop' => $trip->stops()->sole()->id]))->toBe(['status' => 'done'])->and($parts->newsFor($this->sello, [])['trips']['value'])->toBe([]);
    $this->actingAs($this->sello)->get('/hq/giving')->assertForbidden();
    $this->actingAs($other)->get("/hq/giving/trips/{$trip->id}")->assertNotFound();
});

it('lets an officer wish, plant and count on the phone', function (): void {
    $parts = app(FieldParts::class);
    $do = fn (string $kind, array $data, $who = null) => $parts->do($kind, $who ?? $this->sipho, ['farmer' => $this->thandi->id, ...$data], now());
    $id = (string) Str::uuid7();
    expect($do('wish.add', ['id' => $id, 'thing' => $this->thing, 'week' => '2027-02-15', 'asked' => 80]))->toBe(['status' => 'done'])->and($do('wish.add', ['id' => $id, 'thing' => $this->thing, 'week' => '2027-02-15', 'asked' => 80])['message'])->toBe('This was sent before.');
    expect($do('wish.add', ['id' => (string) Str::uuid7(), 'thing' => 'crop:nothing', 'week' => '2027-02-15', 'asked' => 80])['message'])->toBe('This is not given any more. Choose something else.');
    expect($do('wish.add', ['id' => (string) Str::uuid7(), 'farmer' => $this->gogo->id, 'thing' => $this->thing, 'week' => '2027-02-15', 'asked' => 80])['message'])->toBe('This farmer is not in your ward any more.');
    ($this->grow)(1000);
    $this->giving->share($this->boss, $this->nursery, $this->thing);
    $one = Allotment::sole();
    expect($do('plants.planted', ['allotment' => $one->id, 'day' => '2027-02-10'])['message'])->toBe('These plants are not there yet.');
    $this->giving->give($this->boss, $one, ['got' => 80, 'proof' => 'staff']);
    $planting = (string) Str::uuid7();
    expect($do('plants.planted', ['allotment' => $one->id, 'day' => '2027-02-10', 'planting' => $planting]))->toBe(['status' => 'done'])->and(Crops\Planting::sole()->id)->toBe($planting);
    expect($do('plants.died', ['allotment' => $one->id, 'plants' => 8])['message'])->toBe('Choose why.')->and($do('plants.died', ['allotment' => $one->id, 'plants' => 8, 'why' => 'insects']))->toBe(['status' => 'done']);
    expect($parts->factsOf([$this->thandi->id], $this->sipho)['plants'][$this->thandi->id]['plants'][0])->died->toBe(8)->planted->toBe('2027-02-10');
});

it('gives seed and feed from the store too', function (): void {
    $this->actingAs($this->boss)->post("/hq/giving/{$this->nursery->id}/goods", ['name' => 'Chicken feed', 'unit' => 'bags', 'picture' => 'feed', 'more' => 3])->assertSessionHasNoErrors();
    $feed = 'goods:'.DB::table('goods')->value('id');
    $this->giving->wish($this->sipho, $this->thandi, $feed, '2027-02-15', 2);
    $this->giving->wish($this->sipho, $this->jabu, $feed, '2027-02-15', 2);
    $this->giving->share($this->boss, $this->nursery, $feed);
    expect(Allotment::pluck('amount')->all())->toBe([2, 1]);
    $this->giving->give($this->boss, Allotment::first(), ['got' => 2, 'proof' => 'staff']);
    expect(DB::table('goods_stock')->value('left'))->toBe(1)->and($this->giving->there($this->nursery, $feed))->toBe(0);
});

it('counts for every level, and warns', function (): void {
    wishOf($this->thandi, 300);
    wishOf($this->gogo, 100);
    $batch = ($this->grow)(300);
    $keys = fn (): array => collect(app(Warnings::class)->find())->map(fn (array $one): string => explode(':', $one['key'])[0])->all();
    expect($keys())->toBe([]);
    $this->travel(2)->days();
    expect($keys())->toBe(['share']);
    $this->giving->share($this->boss, $this->nursery, $this->thing);
    $trip = carTo();
    $this->giving->give($this->sello, Allotment::where('farmer_id', $this->thandi->id)->sole(), ['got' => 200, 'proof' => 'card']);
    CountGiving::count($this->at['ward']->id);
    CountGiving::count($this->at['otherWard']->id);
    $this->actingAs(person('group-ceo', Area::nation()))->get('/hq/giving/numbers')->assertInertia(fn (Page $page) => $page->component('distribution/Numbers')->where('things.0.asked', 400)->where('things.0.given', 200)->where('things.0.ready', 100)->where('below.0.name', 'KwaZulu-Natal'));
    $this->get("/hq/giving/batch/{$batch->id}")->assertInertia(fn (Page $page) => $page->where('farms.0.name', $this->thandi->number))->assertDontSee('"Thandi"', false);
    $this->travel(3)->days();
    expect($keys())->toBe(['trip'])->and($trip->refresh()->state)->toBe('planned');
});
