<?php

use App\Platform\Brand\Brand;
use App\Platform\Brand\Colour;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

$look = ['name' => 'Green Valley', 'main' => '#1B6ECB', 'menu' => '#14281E'];

it('changes the name and the colours on every page', function () use ($look): void {
    $this->actingAs(owner())->post('/hq/brand', $look)->assertSessionHasNoErrors();
    auth()->logout();

    $this->get('/sign-in')->assertOk()->assertSee('--color-main:#1B6ECB', false)->assertSee('--color-menu:#14281E', false);
});

it('refuses colours that make words hard to read', function (array $change, string $field) use ($look): void {
    $this->actingAs(owner())->post('/hq/brand', [...$look, ...$change])->assertSessionHasErrors($field);
    expect(app(Brand::class)->get())->toBe(Brand::DEFAULTS);
})->with([
    [['menu' => '#FFC01F'], 'menu'], [['main' => '#FFFFAA'], 'main'],
    [['main' => '}</style><script>'], 'main'], [['name' => ''], 'name'],
]);

it('chooses readable words for any colour', function (): void {
    foreach (['#FFC01F', '#12804A', '#808080', '#FFFFFF', '#000000', '#CE3A20'] as $colour) {
        expect(Colour::contrast($colour, Colour::textOn($colour)))->toBeGreaterThan(3.9);
    }
});

it('draws the logo again, makes it smaller, and serves it to everybody', function () use ($look): void {
    Storage::fake();
    $this->actingAs(owner())->post('/hq/brand', [...$look, 'logo' => UploadedFile::fake()->image('logo.jpg', 2000, 1000)])->assertSessionHasNoErrors();
    $logo = app(Brand::class)->get()['logo'];
    auth()->logout();

    $this->get("/brand/{$logo}")->assertOk()->assertHeader('Content-Type', 'image/png');
    expect(getimagesizefromstring(Storage::get("brand/{$logo}")))->toMatchArray([0 => 800, 1 => 400]);
});

it('refuses a drawing that can hold a script', function () use ($look): void {
    $this->actingAs(owner())->post('/hq/brand', [
        ...$look, 'logo' => realFile('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>'),
    ])->assertSessionHasErrors('logo');
});
