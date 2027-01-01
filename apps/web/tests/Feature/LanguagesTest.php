<?php

use App\Platform\History\HistoryEntry;
use App\Platform\Languages\Languages;
use App\Platform\Languages\Translation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;

function sound(): UploadedFile
{
    // The first bytes of a real WebM file.
    return realFile('voice.webm', hex2bin('1a45dfa39f4286810142f7810142f2810442f381084282847765626d42878104428581021853806701ffffffffffffff').str_repeat("\0", 200));
}

it('gives every language a text for every key, with English where one is missing', function (): void {
    $languages = app(Languages::class);
    foreach (array_keys(Languages::GROUPS) as $group) {
        foreach (array_keys(Languages::NAMES) as $language) {
            expect(array_keys($languages->pack($language, $group)['texts']))->toBe(array_keys($languages->source($group)));
        }
    }
    expect($languages->pack('zu', 'farmer')['texts']['farmer.yes'])->toBe('Yebo')
        ->and($languages->pack('xh', 'farmer')['texts']['farmer.yes'])->toBe('Yes');
});

it('only ships drafts that keep the blanks and have no unknown keys', function (): void {
    $languages = app(Languages::class);
    foreach (glob(base_path('texts/*/*.json')) as $file) {
        $texts = json_decode(file_get_contents($file), true);
        $source = $languages->source(basename($file, '.json'));
        expect(array_diff_key($texts, $source))->toBe([]);
        foreach ($texts as $key => $text) {
            preg_match_all('/\{[a-z]+\}/', $source[$key], $blanks);
            foreach ($blanks[0] as $blank) {
                expect($text)->toContain($blank);
            }
        }
    }
});

it('keeps a draft away from visitors until a person checked every text', function (): void {
    $this->actingAs(owner());
    $this->put('/hq/languages/zu/farmer/open', ['open' => true])->assertSessionHasErrors('open');

    $rows = app(Languages::class)->rows('zu', 'farmer');
    foreach ($rows as $row) {
        $this->put('/hq/languages/zu', ['key' => $row['key'], 'text' => $row['text']])->assertSessionHasNoErrors();
    }
    $this->put('/hq/languages/zu/farmer/open', ['open' => true])->assertSessionHasNoErrors();

    expect(app(Languages::class)->open('farmer'))->toBe(['en', 'zu'])
        ->and(app(Languages::class)->open('site'))->toBe(['en'])
        ->and(HistoryEntry::where('action', 'text.checked')->count())->toBe(count($rows));
});

it('asks for a new look when the English text changes', function (): void {
    $this->actingAs(owner())->put('/hq/languages/zu', ['key' => 'farmer.yes', 'text' => 'Yebo']);
    $checked = fn () => collect(app(Languages::class)->rows('zu', 'farmer'))->firstWhere('key', 'farmer.yes')['checked'];
    expect($checked())->toBeTrue();

    Translation::where('key', 'farmer.yes')->update(['checked_for' => 'made for an older English text']);
    expect($checked())->toBeFalse();
});

it('refuses a translation that loses the name of the farmer', function (): void {
    $this->actingAs(owner())->put('/hq/languages/zu', ['key' => 'farmer.hello', 'text' => 'Sawubona'])
        ->assertSessionHasErrors(['text' => 'Keep {name} in the text. The platform fills it in.']);
});

it('never lets English or an unknown text be overwritten', function (): void {
    $this->actingAs(owner());
    $this->put('/hq/languages/en', ['key' => 'farmer.yes', 'text' => 'Yep'])->assertNotFound();
    $this->put('/hq/languages/zu', ['key' => 'farmer.nothing', 'text' => 'x'])->assertNotFound();
});

it('keeps a recording, plays it to everybody, and forgets it when the text changes', function (): void {
    Storage::fake();
    $this->actingAs(owner())->post('/hq/languages/zu/voice', ['key' => 'farmer.yes', 'voice' => sound()])->assertSessionHasNoErrors();

    $address = app(Languages::class)->pack('zu', 'farmer')['voices']['farmer.yes'];
    auth()->logout();
    $this->get($address)->assertOk()->assertHeader('Content-Type', 'audio/webm');

    $this->actingAs(owner())->put('/hq/languages/zu', ['key' => 'farmer.yes', 'text' => 'Yebo, kulungile']);
    expect(app(Languages::class)->pack('zu', 'farmer')['voices'])->toBe([]);

    $this->post('/hq/languages/zu/voice', ['key' => 'farmer.yes', 'voice' => sound()]);
    expect(Storage::allFiles('voice'))->toHaveCount(1);
    $this->delete('/hq/languages/zu/voice', ['key' => 'farmer.yes']);
    expect(Storage::allFiles('voice'))->toBe([]);
});

it('refuses a file that is not sound, whatever its name says', function (): void {
    Storage::fake();
    $this->actingAs(owner())->post('/hq/languages/zu/voice', [
        'key' => 'farmer.yes', 'voice' => realFile('voice.webm', '<script>alert(1)</script>'),
    ])->assertSessionHasErrors('voice');
    expect(Storage::allFiles())->toBe([]);
});

it('remembers the language a visitor chose', function (): void {
    $this->post('/language', ['language' => 'zu'])->assertCookie('language', 'zu');
    $this->post('/language', ['language' => 'klingon'])->assertSessionHasErrors('language');
    $this->actingAs(owner())->post('/language', ['language' => 'xh']);
    expect(auth()->user()->fresh()->language)->toBe('xh');
});

it('shows the pages to the owner only', function (string $address): void {
    $this->get($address)->assertRedirect('/sign-in');
    $this->actingAs(owner())->get($address)->assertOk()->assertInertia(fn (Page $page) => $page->has('brand.name'));
})->with(['/hq/languages', '/hq/languages/zu/farmer', '/hq/languages/en/site', '/hq/look?language=zu', '/hq/brand']);
