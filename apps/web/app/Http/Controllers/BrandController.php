<?php

namespace App\Http\Controllers;

use App\Platform\Brand\Brand;
use App\Platform\Brand\Colour;
use App\Platform\History\History;
use GdImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BrandController
{
    public function __construct(private readonly Brand $brand, private readonly History $history) {}

    public function show(): Response
    {
        return Inertia::render('hq/Brand', ['saved' => $this->brand->get(), 'standard' => Brand::DEFAULTS]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:40',
            'main' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'menu' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048|dimensions:max_width=4000,max_height=4000',
            'removeLogo' => 'boolean',
        ], [
            'name.*' => 'Write a name of at most 40 letters.',
            'main.*' => 'Write a colour like #12804A.',
            'menu.*' => 'Write a colour like #0B3B29.',
            'logo.*' => 'Use a PNG, JPG or WebP picture of at most 2 MB.',
        ]);
        if (Colour::contrast($data['menu'], '#FFFFFF') < 4.5) {
            throw ValidationException::withMessages(['menu' => 'White words on this colour are hard to read. Choose a darker one.']);
        }
        if (Colour::contrast($data['main'], '#FFFFFF') < 3) {
            throw ValidationException::withMessages(['main' => 'Buttons in this colour are hard to see on a white page. Choose a darker one.']);
        }

        $before = $this->brand->get();
        $logo = match (true) {
            $request->hasFile('logo') => $this->keepLogo($request->file('logo')),
            (bool) ($data['removeLogo'] ?? false) => null,
            default => $before['logo'],
        };
        $after = ['name' => trim($data['name']), 'main' => strtoupper($data['main']), 'menu' => strtoupper($data['menu']), 'logo' => $logo];
        $this->brand->put($after);
        $this->history->record('brand.changed', 'brand', 'brand', 'the brand', $before, $after);

        return back()->with('notice', 'The new look is live');
    }

    public function logo(string $file): StreamedResponse
    {
        abort_unless(Storage::exists("brand/{$file}"), 404);

        return Storage::response("brand/{$file}", $file, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    /** Draws the picture again as a PNG: what was hidden in the file is gone, and it is never too big. */
    private function keepLogo(UploadedFile $file): string
    {
        $picture = @imagecreatefromstring($file->getContent());
        if (! $picture instanceof GdImage) {
            throw ValidationException::withMessages(['logo' => 'This picture cannot be opened. Try another one.']);
        }
        $part = min(1, 800 / imagesx($picture), 400 / imagesy($picture));
        $width = max(1, (int) round(imagesx($picture) * $part));
        $height = max(1, (int) round(imagesy($picture) * $part));
        $small = imagecreatetruecolor($width, $height);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $picture, 0, 0, 0, 0, $width, $height, imagesx($picture), imagesy($picture));
        ob_start();
        imagepng($small, null, 9);
        $name = Str::uuid7().'.png';
        Storage::put("brand/{$name}", (string) ob_get_clean());

        return $name;
    }
}
