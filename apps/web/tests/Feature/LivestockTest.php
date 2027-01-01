<?php

use App\Platform\History\HistoryEntry;
use App\Platform\Modules\ModuleManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Farmers\Farmer;
use Modules\Farmers\Farmers;
use Modules\Livestock\Alarm;
use Modules\Livestock\Animals;
use Modules\Livestock\CountAnimals;
use Modules\Livestock\Group;
use Modules\Livestock\Kind;
use Modules\Livestock\Outlook;
use Modules\Livestock\Problem;
use Modules\Livestock\StartContent;

beforeEach(function (): void {
    Storage::fake();
    $this->travelTo('2027-01-15 10:00'); // a Friday
    app(ModuleManager::class)->switch('livestock', true);
    $this->at = places();
    $this->sipho = person('field-officer', $this->at['ward'], 'Sipho');
    $this->sipho->update(['phone' => '+27820000002']);
    $this->admin = person('programme-administrator', null, 'Sibusiso');
    app(StartContent::class)->add();
    Kind::query()->update(['published_at' => now()]);
    $this->thandi = keeper('Thandi', ['phone' => '+27821234567']);
});

/** @param array<string, mixed> $more */
function keeper(string $name, array $more = [], string $at = 'ward'): Farmer
{
    return app(Farmers::class)->add(test()->sipho, test()->at[$at], ['name' => $name, 'farms' => ['eggs'], ...$more]);
}

function kind(string $key): Kind
{
    return Kind::where('key', $key)->sole();
}

function keeps(string $kind = 'layers', int $number = 100, int $weeks = 30, ?Farmer $farmer = null): Group
{
    return app(Animals::class)->add(test()->sipho, $farmer ?? test()->thandi, kind($kind), ['number' => $number, 'weeks' => $weeks, 'day' => today()])->load(['kind', 'farmer']);
}

/** @param array<string, mixed> $data */
function onDay(Group $group, string $kind, array $data = [], ?Carbon $day = null): ?string
{
    return app(Animals::class)->day(test()->sipho, $group, $kind, $day ?? today(), $data);
}

it('knows how many eggs hens lay at each age', function (): void {
    $hens = kind('layers');
    expect(array_map(fn (float $weeks) => round($hens->lays($weeks), 3), [19, 20, 23, 26, 53, 80, 120]))->toBe([0.0, 0.09, 0.495, 0.9, 0.775, 0.65, 0.65])
        ->and(kind('tilapia')->lays(30))->toBe(0.0);
    $day = fn (string $text) => Carbon::parse($text);
    // Her own hens lay 60 a day where the book says 90. Then next month we also expect less.
    $own = fn (string $week) => round(Outlook::weeks($hens, 100, $day('2026-07-17'), $day('2027-01-15'), 30, 60)[$week][0] / 7, 1);
    expect(Outlook::eggs(100, 0.9, 0.9, 60))->toBe(60.0)->and(Outlook::eggs(100, 0.9, 0.0, 5))->toBe(90.0)->and($own('2027-01-18'))->toBe(59.7)->and($own('2027-07-19'))->toBe(51.7);
    // Chickens for meat that are big on 29 January come in the week of 25 January, or later after a medicine.
    expect(Outlook::weeks(kind('broilers'), 50, $day('2026-12-18'), $day('2027-01-15'), 8))->toBe(['2027-01-25' => [50.0, 100.0]])
        ->and(array_keys(Outlook::weeks(kind('broilers'), 50, $day('2026-12-18'), $day('2027-01-15'), 8, null, null, $day('2027-02-10'))))->toBe(['2027-02-08'])
        ->and(Outlook::weeks(kind('tilapia'), 50, $day('2027-01-15'), $day('2027-01-15'), 8))->toBe([]);
    expect(Outlook::tooMany($hens, 1, 10))->toBeFalse()->and(Outlook::tooMany($hens, 2, 98))->toBeTrue()->and(Outlook::tooMany($hens, 2, 500))->toBeFalse();
});

it('writes down a day with hens, and the history never holds the name', function (): void {
    $this->actingAs($this->sipho)->post("/hq/farmers/{$this->thandi->id}/animals", ['animals' => kind('layers')->id, 'number' => 100, 'weeks' => 30, 'day' => '2027-01-15', 'name' => 'Big house'])->assertSessionHasNoErrors();
    $hens = Group::sole();
    $url = "/hq/animals/{$hens->id}/day";
    $this->post($url, ['kind' => 'eggs', 'day' => '2027-01-15', 'count' => 60, 'broken' => 2])->assertSessionHasNoErrors();
    $this->post($url, ['kind' => 'eggs', 'day' => '2027-01-15', 'count' => 20])->assertSessionHasNoErrors();
    $this->post($url, ['kind' => 'feed', 'day' => '2027-01-15', 'kg' => 12.5])->assertSessionHasNoErrors();
    $this->post($url, ['kind' => 'dead', 'day' => '2027-01-15', 'count' => 1])->assertSessionHas('notice', 'Saved');
    $this->post($url, ['kind' => 'sold', 'day' => '2027-01-15', 'count' => 9, 'kg' => 18])->assertSessionHasNoErrors();
    expect($hens->refresh())->eggs->toBe(80)->number->toBe(90)->dead->toBe(1)->sold->toBe(9)->feed_kg->toBe('12.5');
    $this->get("/hq/farmers/{$this->thandi->id}/animals")->assertInertia(fn (Page $page) => $page->component('animals/Farm')->where('groups.0.eggDays', ['2027-01-15' => 80])->where('groups.0.deadWeek', 1)->has('groups.0.diary', 5));
    $this->put("/hq/animals/{$hens->id}", ['number' => 88])->assertSessionHasNoErrors();
    expect($hens->refresh()->number)->toBe(88);
    $this->post("/hq/animals/{$hens->id}/end", ['reason' => 'finished']);
    expect($hens->refresh()->ended_on)->not->toBeNull()->and(HistoryEntry::where('subject_id', $this->thandi->id)->pluck('subject_name')->unique()->all())->toBe([$this->thandi->number]);
});

it('explains what is wrong', function (): void {
    $hens = keeps(number: 10);
    $pond = keeps('tilapia', 300, 0);
    $this->actingAs($this->sipho);
    $this->post("/hq/animals/{$hens->id}/day", ['kind' => 'dead', 'day' => '2027-01-15', 'count' => 11])->assertSessionHasErrors(['count' => 'There are only 10 now. Look at the number again.']);
    $this->post("/hq/animals/{$hens->id}/day", ['kind' => 'dead', 'day' => '2027-01-15', 'count' => 0])->assertSessionHasErrors(['count' => 'Write how many.']);
    $this->post("/hq/animals/{$hens->id}/day", ['kind' => 'eggs', 'day' => '2027-01-15', 'count' => 800])->assertSessionHasErrors('count');
    $this->post("/hq/animals/{$hens->id}/day", ['kind' => 'eggs', 'day' => '2027-01-15', 'count' => 8, 'broken' => 9])->assertSessionHasErrors('broken');
    $this->post("/hq/animals/{$pond->id}/day", ['kind' => 'eggs', 'day' => '2027-01-15', 'count' => 8])->assertSessionHasErrors('kind');
    $this->post("/hq/animals/{$pond->id}/day", ['kind' => 'pond', 'day' => '2027-01-15', 'temperature' => 90])->assertSessionHasErrors(['temperature', 'colour']);
    $this->post("/hq/animals/{$pond->id}/day", ['kind' => 'pond', 'day' => '2027-01-15', 'temperature' => 24.5, 'colour' => 'green'])->assertSessionHasNoErrors();
    $this->post("/hq/animals/{$hens->id}/medicine", ['kind' => 'medicine', 'day' => '2027-01-15', 'medicine' => 'White bag', 'waitMeat' => 5])->assertSessionHasErrors(['waitEggs' => 'Write the waiting days for eggs.']);
    $this->post("/hq/animals/{$hens->id}/problem", ['kind' => 'gasping'])->assertSessionHasErrors('kind');
});

it('keeps eggs and meat away while there is medicine in them', function (): void {
    $hens = keeps();
    $this->actingAs($this->sipho);
    $give = fn (string $name, int $eggs, int $meat) => $this->post("/hq/animals/{$hens->id}/medicine", ['kind' => 'medicine', 'day' => '2027-01-14', 'medicine' => $name, 'waitEggs' => $eggs, 'waitMeat' => $meat])->assertSessionHasNoErrors();
    $give('White bag', 7, 14);
    // A short wait never ends a longer one.
    $give('Vitamins', 0, 0);
    expect($hens->refresh())->eggs_safe_on->toDateString()->toBe('2027-01-21')->meat_safe_on->toDateString()->toBe('2027-01-28');
    // Hens lay on. The eggs are written down and thrown away: no harvest, and nobody did something wrong.
    $this->post("/hq/animals/{$hens->id}/day", ['kind' => 'eggs', 'day' => '2027-01-15', 'count' => 80])->assertSessionHas('notice', fn (string $text) => str_contains($text, 'do not eat or sell'));
    expect($hens->refresh()->eggs)->toBe(0)->and(Problem::count())->toBe(0);
    $this->post("/hq/animals/{$hens->id}/day", ['kind' => 'sold', 'day' => '2027-01-15', 'count' => 5]);
    expect(Problem::sole()->kind)->toBe('too-early');
    $this->travelTo('2027-01-21 08:00');
    $this->post("/hq/animals/{$hens->id}/day", ['kind' => 'eggs', 'day' => '2027-01-21', 'count' => 80])->assertSessionHas('notice', 'Saved');
    expect($hens->refresh()->eggs)->toBe(80);
});

it('warns when too many die, and makes an alarm when it happens on three farms', function (): void {
    $hens = keeps();
    expect(onDay($hens, 'dead', ['count' => 1]))->toBeNull()->and(onDay($hens, 'dead', ['count' => 2]))->toBe('deaths')->and(onDay($hens, 'dead', ['count' => 2]))->toBe('deaths');
    // The office hears it once for each flock.
    expect(Problem::where('kind', 'deaths')->count())->toBe(1)->and(Alarm::count())->toBe(0);
    onDay(keeps(farmer: keeper('Nomsa')), 'dead', ['count' => 10]);
    // Fish do not make hens sick, and another ward is far away.
    onDay(keeps('tilapia', 300, 0, keeper('Jabu')), 'dead', ['count' => 100]);
    onDay(keeps(farmer: keeper('Far', at: 'farWard')), 'dead', ['count' => 50]);
    expect(Alarm::count())->toBe(0);
    onDay(keeps('broilers', farmer: keeper('Bheki')), 'dead', ['count' => 10]);
    onDay(keeps('broilers', farmer: keeper('Gogo')), 'dead', ['count' => 10]);
    $alarm = Alarm::sole();
    expect($alarm)->about->toBe('birds')->farms->toBe(4)->area_id->toBe($this->at['ward']->id);

    $this->actingAs($this->thandi->refresh()->user)->get('/my/animals')->assertInertia(fn (Page $page) => $page->where('alarms', ['birds']));
    $this->actingAs(person('ward-manager', $this->at['farWard']))->get('/hq/animals')->assertInertia(fn (Page $page) => $page->has('alarms', 0));
    $this->post("/hq/animals/alarms/{$alarm->id}/close", ['done' => 'x'])->assertNotFound();
    $this->actingAs($this->sipho)->get('/hq/animals')->assertInertia(fn (Page $page) => $page->component('animals/Outlook')->where('alarms.0.farms', 4)->where('alarms.0.ward', 'Ward 12'));
    $this->post("/hq/animals/alarms/{$alarm->id}/close", ['done' => ''])->assertSessionHasErrors('done');
    $this->post("/hq/animals/alarms/{$alarm->id}/close", ['done' => 'The state vet took samples.'])->assertSessionHasNoErrors();
    expect($alarm->refresh()->closed_by)->toBe('Sipho')->and(HistoryEntry::where('action', 'alarm.closed')->count())->toBe(1);
    onDay(keeps(farmer: keeper('Zanele')), 'dead', ['count' => 10]);
    expect(Alarm::whereNull('closed_at')->count())->toBe(1);
});

it('asks for the vaccine of the plan, which only a vet fills in', function (): void {
    expect(Kind::all()->flatMap(fn (Kind $one) => $one->plan)->all())->toBe([]);
    kind('broilers')->update(['plan' => [['day' => 7, 'name' => 'First drop'], ['day' => 21, 'name' => 'Second drop']]]);
    $birds = keeps('broilers', 50, 1)->refresh();
    expect($birds->due())->toBe('First drop');
    app(Animals::class)->medicine($this->sipho, $birds, 'vaccine', today(), ['medicine' => 'First drop', 'waitMeat' => 21]);
    expect($birds->refresh()->due())->toBeNull()->and($birds->meat_safe_on->toDateString())->toBe('2027-02-05');
    $this->travelTo('2027-01-27 10:00');
    expect($birds->due())->toBe('Second drop');
    $this->travelTo('2027-04-27 10:00');
    expect($birds->due())->toBeNull();
});

it('counts the eggs and the fish that come by ward and week', function (): void {
    $hens = keeps(number: 100, weeks: 26);
    foreach (range(1, 6) as $ago) {
        onDay($hens, 'eggs', ['count' => 50], today()->subDays($ago));
    }
    keeps('layers', 200, 53, keeper('Nomsa'));
    keeps('tilapia', 300, 30, keeper('Jabu'));
    $gone = keeper('Gone');
    keeps('tilapia', 900, 30, $gone);
    app(Farmers::class)->leave($gone, true, null);
    app(CountAnimals::class)->count($this->at['ward']);
    $week = fn (string $kind, string $week) => DB::table('ward_animals')->where('kind_id', kind($kind)->id)->where('week', $week)->first();
    // Friday, Saturday and Sunday are left of this week: 50 a day from her own hens, and 155 from the book.
    expect($week('layers', '2027-01-11')->amount)->toBeBetween(600, 620)->and($week('layers', '2027-01-18')->amount)->toBeBetween(1420, 1440)
        ->and($week('tilapia', '2027-01-25'))->amount->toBe(300)->kg->toBe('120.0');
    $this->actingAs(person('ward-manager', $this->at['ward']))->get('/hq/animals?kind='.kind('tilapia')->id)->assertInertia(fn (Page $page) => $page->component('animals/Outlook')->has('weeks', 8)->has('kinds', 2)->where('weeks.2.amount', 300)->where('wards.0.name', 'Ward 12'));
});

it('brings a problem to the office and the answer back to the farmer', function (): void {
    $hens = keeps();
    $user = $this->thandi->refresh()->user;
    $this->actingAs($user)->get('/my/animals')->assertInertia(fn (Page $page) => $page->component('animals/Mine')->has('groups', 1)->where('groups.0.called', 'Laying hens'));
    $photo = realFile('hen.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAIAAAACUFjqAAAAEklEQVR4nGP4z8CAB+GTG8HSALfKY52fTcuYAAAAAElFTkSuQmCC'));
    $this->post("/my/animals/{$hens->id}/problem", ['kind' => 'cough', 'photo' => $photo])->assertSessionHasNoErrors();
    $this->post("/my/animals/{$hens->id}/day", ['kind' => 'eggs', 'count' => 70])->assertSessionHasNoErrors();
    expect(DB::table('animal_diary')->sole()->on_day)->toBe('2027-01-15');
    $problem = Problem::sole();
    $this->get("/hq/animals/problems/{$problem->id}/photo")->assertOk();
    $this->get('/hq/animals/problems')->assertForbidden();
    $this->actingAs($this->sipho)->get('/hq/animals/problems')->assertInertia(fn (Page $page) => $page->where('problems.0.farmer.name', 'Thandi'));
    $this->post("/hq/animals/problems/{$problem->id}/answer", ['answer' => 'Keep them apart. I bring the vet today.', 'solved' => false])->assertSessionHasNoErrors();
    $this->actingAs($user)->get('/my/animals')->assertInertia(fn (Page $page) => $page->where('groups.0.problems.0.answer', 'Keep them apart. I bring the vet today.'));
    $this->post('/my/animals/'.keeps(farmer: keeper('Nomsa'))->id.'/day', ['kind' => 'eggs', 'count' => 1])->assertNotFound();
});

it('lets only the right person set the numbers and the medicines, with a name', function (): void {
    $this->actingAs($this->sipho)->get('/hq/animals/list')->assertForbidden();
    $this->actingAs($this->admin)->get('/hq/animals/list')->assertInertia(fn (Page $page) => $page->has('kinds', 6)->has('medicines', 0));
    $form = ['picture' => 'duck', 'name' => ['en' => 'Geese'], 'farm' => 'chickens', 'type' => 'meat', 'readyWeeks' => 16, 'kgEach' => 5, 'deathsLimit' => 2, 'plan' => [['day' => 20, 'name' => 'B'], ['day' => 2, 'name' => 'A']]];
    $this->post('/hq/animals/list', $form)->assertSessionHasNoErrors();
    $this->post('/hq/animals/list', [...$form, 'readyWeeks' => null])->assertSessionHasErrors('readyWeeks');
    $this->post('/hq/animals/list', [...$form, 'type' => 'eggs', 'layFrom' => 20, 'layUntil' => 10, 'layBest' => 90, 'layLast' => 95])->assertSessionHasErrors(['layUntil', 'layLast']);
    $geese = Kind::whereNull('key')->sole();
    expect(array_column($geese->plan, 'name'))->toBe(['A', 'B']);
    $this->put("/hq/animals/list/{$geese->id}/open", ['open' => true])->assertSessionHasErrors('checkedBy');
    $this->put("/hq/animals/list/{$geese->id}/open", ['open' => true, 'checkedBy' => 'Dr Mokoena'])->assertSessionHasNoErrors();
    $this->post('/hq/animals/medicines', ['name' => 'White bag', 'waitEggs' => 7, 'waitMeat' => 14])->assertSessionHasNoErrors();
    $this->post('/hq/animals/medicines', ['name' => 'White bag', 'waitEggs' => 9, 'waitMeat' => 14]);
    expect(DB::table('medicines')->sole()->wait_eggs)->toBe(9);
});

it('moves the animals of a double', function (): void {
    $hens = keeps(farmer: $double = keeper('Thandi N'));
    onDay($hens, 'eggs', ['count' => 10]);
    app(Farmers::class)->merge($this->thandi, $double);
    expect($hens->refresh()->farmer_id)->toBe($this->thandi->id)->and(DB::table('animal_diary')->sole()->farmer_id)->toBe($this->thandi->id);
});

it('does the work of a phone once, in order, with a photo at the end', function (): void {
    app(ModuleManager::class)->switch('field-app', true);
    $token = signInPhone();
    [$hens, $problem] = [(string) Str::uuid7(), (string) Str::uuid7()];
    $f = ['farmer' => $this->thandi->id, 'group' => $hens];
    $day = ['day' => '2027-01-15'];
    $work = [
        piece('animals.add', ['farmer' => $this->thandi->id, 'id' => $hens, 'animals' => kind('layers')->id, 'name' => null, 'number' => 50, 'weeks' => 30, ...$day]),
        piece('animals.day', [...$f, ...$day, 'kind' => 'eggs', 'count' => 40, 'broken' => null, 'kg' => null, 'temperature' => null, 'colour' => null]),
        piece('animals.medicine', [...$f, ...$day, 'kind' => 'medicine', 'medicine' => 'White bag', 'waitEggs' => 7, 'waitMeat' => 14]),
        piece('animals.problem', [...$f, 'id' => $problem, 'kind' => 'cough', 'note' => null]),
    ];
    expect(array_column(sendWork($token, ...$work), 'status'))->toBe(array_fill(0, 4, 'done'));
    sendWork($token, ...$work);
    expect(DB::table('animal_diary')->count())->toBe(2);
    $image = 'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAIAAAACUFjqAAAAEklEQVR4nGP4z8CAB+GTG8HSALfKY52fTcuYAAAAAElFTkSuQmCC';
    $this->withToken($token)->postJson('/api/v1/photos', ['id' => (string) Str::uuid7(), 'farmer' => $this->thandi->id, 'image' => $image, 'about' => "animal:{$problem}"])->assertJsonPath('status', 'done');
    expect(Problem::find($problem)->photo_path)->toStartWith('animals/');
    $this->getJson('/api/v1/sync')->assertJsonPath('farmers.0.animals.0.eggsSafe', '2027-01-22')->assertJsonCount(6, 'news.animals.value.kinds');
    expect(sendWork($token, piece('animals.day', [...$f, ...$day, 'kind' => 'dead', 'count' => 51]), piece('animals.end', [...$f, 'group' => (string) Str::uuid7(), 'reason' => 'finished'])))
        ->sequence(fn ($one) => $one->message->toContain('only 50'), fn ($one) => $one->message->toBe('These animals are not there any more.'));
});
