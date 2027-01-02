<?php

namespace Modules\Privacy;

use App\Platform\Languages\Languages;
use App\Platform\Privacy\PersonData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Plain;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;

/** The farmer sees everything at once, and asks for the rest with one touch. */
class MineController
{
    public function __construct(private readonly Rights $rights, private readonly Languages $languages) {}

    public function show(Request $request, Paper $paper, PersonData $data): Response
    {
        $farmer = $this->mine($request);
        $wanted = $request->user()->language;

        return Inertia::render('privacy/Mine', [
            'pack' => $this->languages->pack(in_array($wanted, $this->languages->open('farmer'), true) ? $wanted : 'en', 'farmer'),
            'paper' => $paper->of($farmer, 20), 'days' => Rights::DAYS, 'wait' => Rights::WAIT,
            'asks' => Ask::where('farmer_id', $farmer->id)->orderByDesc('created_at')->limit(10)->get()->map(fn (Ask $one): array => $one->toPage()),
            'goes' => array_values(array_filter(array_map(fn (array $one): ?string => $one['goes'], $data->parts()))),
            'stays' => array_values(array_map(fn (array $one): array => ['what' => $one['stays'], 'why' => $one['why'], 'years' => $one['years']], array_filter($data->parts(), fn (array $one): bool => $one['stays'] !== null))),
        ]);
    }

    public function file(Request $request, Paper $paper): Plain
    {
        $farmer = $this->mine($request);
        $ask = $this->rights->ask($request->user(), $farmer, 'see', null, 'page');
        $this->rights->done($request->user(), $ask, 'The farmer took the file along.');

        return response($paper->file($farmer), 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Content-Disposition' => 'attachment; filename="my-data.txt"', 'Cache-Control' => 'no-store']);
    }

    public function ask(Request $request): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(['correct', 'erase', 'stop'])], 'words' => 'nullable|string|max:500']);
        try {
            $this->rights->ask($request->user(), $this->mine($request), $data['kind'], $data['words'] ?? null, 'page');
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['words' => $wrong->getMessage()]);
        }

        return back();
    }

    public function takeBack(Request $request, Ask $ask): RedirectResponse
    {
        abort_unless($ask->farmer_id === $this->mine($request)->id, 404);
        try {
            $this->rights->takeBack($request->user(), $ask);
        } catch (Wrong) {
            // It is over already, and the page shows it.
        }

        return back();
    }

    private function mine(Request $request): Farmer
    {
        return Farmer::query()->here()->where('user_id', $request->user()->id)->firstOrFail();
    }
}
