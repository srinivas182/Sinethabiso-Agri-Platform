<?php

namespace Modules\Farmers;

use App\Platform\Languages\Languages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The farmer herself: what she said yes to, and the way to change it without asking anybody. */
class MineController
{
    public function show(Request $request, Languages $languages): Response
    {
        $farmer = $this->mine($request);
        $wanted = $request->user()->language;

        return Inertia::render('farmers/Mine', [
            'name' => $farmer->name, 'number' => $farmer->number,
            'answers' => (object) $farmer->answers,
            'purposes' => array_column(Purpose::cases(), 'value'),
            'pack' => $languages->pack(in_array($wanted, $languages->open('farmer'), true) ? $wanted : 'en', 'farmer'),
        ]);
    }

    public function answer(Request $request, Farmers $farmers): RedirectResponse
    {
        $data = $request->validate(['purpose' => ['required', Rule::enum(Purpose::class)], 'answer' => 'required|boolean']);
        $farmers->answer($request->user(), $this->mine($request), Purpose::from($data['purpose']), (bool) $data['answer']);

        return back();
    }

    private function mine(Request $request): Farmer
    {
        return Farmer::query()->here()->where('user_id', $request->user()->id)->firstOrFail();
    }
}
