<?php

use App\Platform\History\HistoryEntry;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Access;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Farmers\Consent;
use Modules\Farmers\Document;
use Modules\Farmers\Farmer;
use Modules\Farmers\Farmers;
use Modules\Farmers\IdNumber;
use Modules\Farmers\Import;
use Modules\Farmers\Purpose;

beforeEach(function (): void {
    Storage::fake();
    app(ModuleManager::class)->switch('farmers', true);
    $this->at = places();
    $this->sipho = person('field-officer', $this->at['ward'], 'Sipho');
});

/** An invented ID number with a right last digit. */
const ID = '8001015009087';

function farmer(array $data = [], array $answers = []): Farmer
{
    return app(Farmers::class)->add(test()->sipho, $data['ward'] ?? test()->at['ward'], [...['name' => 'Thandi'], ...array_diff_key($data, ['ward' => 1])], $answers);
}

it('knows a right ID number from a wrong one', function (): void {
    expect(IdNumber::clean('800101 5009 087'))->toBe(ID)
        ->and(IdNumber::clean('8001015009088'))->toBeNull()
        ->and(IdNumber::clean('a1234567'))->toBe('A1234567')
        ->and(IdNumber::clean('12345'))->toBeNull();
});

it('adds a farmer with answers, a photo and a place, who can then sign in', function (): void {
    $this->actingAs($this->sipho)->post('/hq/farmers', [
        'name' => ' Thandi  Nkosi ', 'phone' => '082 123 4567', 'id_number' => ID, 'area' => $this->at['ward']->id, 'language' => 'en',
        'farms' => ['vegetables', 'eggs'], 'adults' => 2, 'children' => 3, 'face' => 2,
        'answers' => ['photo' => '1', 'place' => '1', 'messages' => '1', 'share' => '0'],
        'latitude' => -28.5, 'longitude' => 30.25, 'photo' => UploadedFile::fake()->image('me.jpg', 3000, 2000),
    ])->assertSessionHasNoErrors();

    $thandi = Farmer::sole();
    expect($thandi->name)->toBe('Thandi Nkosi')
        ->and($thandi->answers)->toEqual(['photo' => true, 'place' => true, 'messages' => true, 'share' => false])
        ->and((float) $thandi->latitude)->toBe(-28.5)
        ->and(getimagesizefromstring(Storage::get($thandi->photo_path))[0])->toBe(720)
        ->and(Consent::count())->toBe(4)
        ->and(app(Access::class)->may($thandi->user, 'own.see'))->toBeTrue();
    // The number is locked away, and the history knows no name.
    expect(DB::table('farmers')->value('id_number'))->not->toContain(ID);
    expect(HistoryEntry::where('subject_type', 'farmer')->get()->toJson())->not->toContain('Thandi')->not->toContain(ID)->not->toContain('28.5');
});

it('keeps nothing that the farmer did not say yes to', function (): void {
    $this->actingAs($this->sipho)->post('/hq/farmers', [
        'name' => 'Nomsa', 'area' => $this->at['ward']->id, 'language' => 'en', 'answers' => ['photo' => '0', 'place' => '0'],
        'latitude' => -28.5, 'longitude' => 30.25, 'photo' => UploadedFile::fake()->image('me.jpg'),
    ])->assertSessionHasNoErrors();
    expect(Farmer::sole())->photo_path->toBeNull()->latitude->toBeNull()
        ->and(Storage::allFiles())->toBe([]);

    $id = Farmer::sole()->id;
    $this->post("/hq/farmers/{$id}/photo", ['photo' => UploadedFile::fake()->image('me.jpg')])->assertSessionHasErrors('photo');
    $this->post("/hq/farmers/{$id}/place", ['latitude' => 1, 'longitude' => 1])->assertSessionHasErrors('place');
});

it('erases the photo and the place the moment the farmer says no, and keeps the proof', function (): void {
    Storage::put('farmers/a.jpg', 'x');
    $thandi = farmer(['photo_path' => 'farmers/a.jpg', 'latitude' => -28, 'longitude' => 30, 'phone' => '+27821234567'], ['photo' => true, 'place' => true]);

    // She does it herself, on her own phone.
    $this->actingAs($thandi->user)->get('/my/answers')->assertOk();
    $this->post('/my/answers', ['purpose' => 'photo', 'answer' => false])->assertSessionHasNoErrors();
    $this->post('/my/answers', ['purpose' => 'place', 'answer' => false])->assertSessionHasNoErrors();

    expect($thandi->fresh())->photo_path->toBeNull()->latitude->toBeNull()
        ->and(Storage::allFiles())->toBe([])
        ->and($thandi->consents()->where('purpose', 'photo')->orderBy('answered_at')->orderBy('id')->pluck('answer')->all())->toBe([true, false])
        ->and($thandi->consents()->first()->words)->toContain('photo of you');
});

it('never lets an answer be changed afterwards, not even in the database', function (): void {
    farmer([], ['photo' => true]);
    DB::table('farmer_consents')->update(['answer' => false]);
})->throws(QueryException::class, 'An answer cannot be changed');

it('shows farmers only to people of the area', function (): void {
    $near = farmer(['name' => 'Near']);
    $far = farmer(['name' => 'Far', 'ward' => $this->at['farWard']]);

    $this->actingAs($this->sipho)->get('/hq/farmers')->assertInertia(fn (Page $page) => $page->has('farmers', 1)->where('farmers.0.name', 'Near'));
    $this->get("/hq/farmers/{$near->id}")->assertOk();
    foreach (['', '/photo', '/card'] as $part) {
        $this->get("/hq/farmers/{$far->id}{$part}")->assertNotFound();
    }
    $this->put("/hq/farmers/{$far->id}", ['name' => 'X'])->assertNotFound();
    $this->post('/hq/farmers', ['name' => 'X', 'area' => $this->at['farWard']->id, 'language' => 'en'])->assertSessionHasErrors('area');
    $this->post("/hq/farmers/{$near->id}/merge", ['double' => $far->id])->assertNotFound();
});

it('hides farmers from HQ, and lets an auditor look but not touch', function (): void {
    $thandi = farmer();
    $this->actingAs(owner())->get('/hq/farmers')->assertForbidden();
    $this->actingAs(person('internal-auditor'))->get("/hq/farmers/{$thandi->id}")->assertOk();
    $this->put("/hq/farmers/{$thandi->id}", ['name' => 'X'])->assertForbidden();
    $this->actingAs($thandi->user ?? person('farmer', $this->at['ward']))->get('/hq/farmers')->assertForbidden();
});

it('never sends the whole ID number to a page', function (): void {
    $thandi = farmer(['id_number' => ID]);
    $this->actingAs($this->sipho)->get("/hq/farmers/{$thandi->id}")->assertInertia(fn (Page $page) => $page->where('farmer.idEnd', '087'))->assertDontSee(ID);
});

it('finds a double by ID, by phone and by a name that sounds the same', function (array $asked, int $found): void {
    farmer(['name' => 'Thandiwe Nkosi', 'phone' => '+27821234567', 'id_number' => ID]);
    $this->actingAs($this->sipho)->postJson('/hq/farmers/doubles', [...$asked, 'area' => $this->at['ward']->id])->assertOk()->assertJsonCount($found, 'doubles');
})->with([
    'the same ID with another name' => [['name' => 'T. N.', 'id_number' => ID], 1],
    'nearly the same name' => [['name' => 'Thandiwe Nkosie'], 1],
    'the phone of the family and a like name' => [['name' => 'Thandi Nkosi', 'phone' => '0821234567'], 1],
    'the phone of the family and another name' => [['name' => 'Bongani Dube', 'phone' => '0821234567'], 0],
    'somebody else' => [['name' => 'Zanele Dlamini'], 0],
]);

it('refuses a second farmer with the same ID number', function (): void {
    farmer(['id_number' => ID]);
    $this->actingAs($this->sipho)->post('/hq/farmers', ['name' => 'Other', 'id_number' => ID, 'area' => $this->at['ward']->id, 'language' => 'en'])->assertSessionHasErrors('id_number');
    expect(Farmer::count())->toBe(1);
});

it('makes one record out of two', function (): void {
    $keep = farmer(['name' => 'Thandi', 'farms' => ['eggs']]);
    $double = farmer(['name' => 'Thandie', 'phone' => '+27821234567', 'id_number' => ID, 'farms' => ['fish']], ['share' => true]);
    $this->actingAs($this->sipho)->post("/hq/farmers/{$keep->id}/merge", ['double' => $double->id])->assertSessionHasNoErrors();

    expect($keep->fresh())->phone->toBe('+27821234567')->farms->toBe(['eggs', 'fish'])->user_id->toBe($double->user_id)
        ->and($keep->fresh()->said(Purpose::Share))->toBeNull();
    $this->get("/hq/farmers/{$double->id}")->assertRedirect("/hq/farmers/{$keep->id}");
    $this->get('/hq/farmers')->assertInertia(fn (Page $page) => $page->has('farmers', 1));
});

it('changes the account of a farmer, but never of a person who works here', function (): void {
    $thandi = farmer(['phone' => '+27821234567']);
    $this->actingAs($this->sipho)->put("/hq/farmers/{$thandi->id}", ['phone' => '0829999999'])->assertSessionHasNoErrors();
    expect($thandi->user->fresh()->phone)->toBe('+27829999999');

    $manager = person('ward-manager', $this->at['ward'], 'Naledi');
    $manager->update(['phone' => '+27820000002']);
    $naledi = farmer(['name' => 'naledi', 'phone' => '+27820000002']);
    expect($naledi->fresh()->user_id)->toBe($manager->id);
    $this->put("/hq/farmers/{$naledi->id}", ['phone' => '0831111111'])->assertSessionHasNoErrors();
    expect($manager->fresh()->phone)->toBe('+27820000002');
});

it('locks papers away, draws photos again, and writes down who looked', function (): void {
    $thandi = farmer();
    $this->actingAs($this->sipho)->post("/hq/farmers/{$thandi->id}/papers", ['kind' => 'id', 'file' => UploadedFile::fake()->image('id.png', 900, 600)])->assertSessionHasNoErrors();
    $this->post("/hq/farmers/{$thandi->id}/papers", ['kind' => 'other', 'file' => realFile('paper.pdf', '<html><script>1</script>')])->assertSessionHasErrors('file');
    $paper = Document::sole();

    $this->get("/hq/farmers/{$thandi->id}/papers/{$paper->id}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect(HistoryEntry::where('action', 'farmer.paper-seen')->count())->toBe(1);
    $this->actingAs(person('field-officer', $this->at['farWard']))->get("/hq/farmers/{$thandi->id}/papers/{$paper->id}")->assertNotFound();
    $this->actingAs(person('internal-auditor'))->get("/hq/farmers/{$thandi->id}/papers/{$paper->id}")->assertForbidden();

    $this->actingAs($this->sipho)->delete("/hq/farmers/{$thandi->id}/papers/{$paper->id}");
    expect(Storage::allFiles())->toBe([]);
});

it('reads a list, explains each mistake, and adds the rest once', function (): void {
    farmer(['name' => 'Old Friend', 'phone' => '+27820000009']);
    $csv = "\xEF\xBB\xBFName;Cell Number;ID Number;Ward\r\n"
        ."Thandi;821234567;;ward 12\r\nNomsa;;".ID.";Ward-31\r\nZanele;12;;Ward 12\r\nLerato;;123;Ward 12\r\n;0821111111;;Ward 12\r\n"
        ."Bongani;;;Ward 99\r\nThandi;0821234567;;12\r\nOld Friend;0820000009;;Ward 12\r\n\r\n";
    $this->actingAs(person('ward-manager', $this->at['region'], 'Naledi'));
    $this->post('/hq/farmers/list', ['area' => $this->at['region']->id, 'list' => realFile('list.csv', $csv)])->assertSessionHasNoErrors();
    $import = Import::sole();
    expect($import)->rows->toBe(8)->good->toBe(3)
        ->and(array_column($import->problems, 'row'))->toBe([4, 5, 6, 7, 8]);
    expect(Farmer::count())->toBe(1);

    $this->post("/hq/farmers/list/{$import->id}");
    $this->post("/hq/farmers/list/{$import->id}");
    expect($import->fresh())->status->toBe('done')->added->toBe(2)->doubles->toBe(1)->path->toBeNull()
        ->and(Farmer::count())->toBe(3)
        ->and(Farmer::where('name', 'Thandi')->sole()->phone)->toBe('+27821234567')
        ->and(Farmer::where('name', 'Nomsa')->sole()->area_id)->toBe($this->at['otherWard']->id)
        ->and(Storage::allFiles())->toBe([])
        // A list is no consent.
        ->and(Consent::count())->toBe(0);
});

it('refuses a list that is no list', function (string $content): void {
    $this->actingAs($this->sipho)->post('/hq/farmers/list', ['area' => $this->at['ward']->id, 'list' => realFile('list.csv', $content)])->assertSessionHasErrors('list');
})->with(["first,second\n1,2\n", "name\n", "PK\x03\x04\x00\x00\x00\x00zip"]);

it('lets a farmer go with a reason, and come back', function (): void {
    $thandi = farmer();
    $this->actingAs($this->sipho)->post("/hq/farmers/{$thandi->id}/left", ['left' => true])->assertSessionHasErrors('reason');
    $this->post("/hq/farmers/{$thandi->id}/left", ['left' => true, 'reason' => 'Moved to town'])->assertSessionHasNoErrors();
    $this->get('/hq/farmers')->assertInertia(fn (Page $page) => $page->has('farmers', 0));
    $this->get('/hq/farmers?show=left')->assertInertia(fn (Page $page) => $page->has('farmers', 1));
    $this->post("/hq/farmers/{$thandi->id}/left", ['left' => false])->assertSessionHasNoErrors();
    expect($thandi->fresh()->left_at)->toBeNull();
});

it('finds a farmer by number, phone, ID and a part of the name', function (string $how): void {
    $thandi = farmer(['name' => 'Thandi Nkosi', 'phone' => '+27821234567', 'id_number' => ID]);
    farmer(['name' => 'Zanele']);
    $search = ['number' => $thandi->number, 'plain' => strtolower(str_replace('-', '', $thandi->number)), 'phone' => '082 123 4567', 'id' => ID, 'name' => 'nkos'][$how];
    $this->actingAs($this->sipho)->get('/hq/farmers?search='.urlencode($search))->assertInertia(fn (Page $page) => $page->has('farmers', 1)->where('farmers.0.id', $thandi->id));
})->with(['number', 'plain', 'phone', 'id', 'name']);

it('finds a number that has only letters, typed without dashes, and still a name that looks like a number', function (): void {
    $letters = farmer(['name' => 'Zanele']);
    DB::table('farmers')->where('id', $letters->id)->update(['number' => 'T-ABCD-EFGH']);
    $name = farmer(['name' => 'Thandekaz Nkosi']);
    $this->actingAs($this->sipho)->get('/hq/farmers?search=tabcdefgh')->assertInertia(fn (Page $page) => $page->has('farmers', 1)->where('farmers.0.id', $letters->id));
    $this->get('/hq/farmers?search=thandekaz')->assertInertia(fn (Page $page) => $page->has('farmers', 1)->where('farmers.0.id', $name->id));
});

it('stops early when a name fits too many farmers, and says so', function (): void {
    foreach (range(1, 301) as $n) {
        $rows[] = ['id' => Str::uuid7(), 'number' => "X{$n}", 'area_id' => $this->at['ward']->id, 'area_path' => $this->at['ward']->path, 'name' => "Thandi {$n}"];
    }
    DB::table('farmers')->insert($rows);
    $this->actingAs($this->sipho)->get('/hq/farmers?search=thandi')->assertInertia(fn (Page $page) => $page->where('many', true)->where('next', null)->has('farmers', 24));
    $this->get('/hq/farmers?search=thandi 30')->assertInertia(fn (Page $page) => $page->where('many', false)->has('farmers', 3));
});
