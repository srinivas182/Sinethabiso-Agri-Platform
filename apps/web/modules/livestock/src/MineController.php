<?php

namespace Modules\Livestock;

use App\Platform\Languages\Languages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;
use Modules\Farmers\Pictures;

/** The farmer herself: her animals, and a few big buttons. */
class MineController
{
    public function show(Request $request, Animals $animals, Languages $languages): Response
    {
        $farmer = $this->mine($request);
        $wanted = $request->user()->language;
        $kinds = Kind::all()->keyBy('id');

        return Inertia::render('animals/Mine', [
            'pack' => $languages->pack(in_array($wanted, $languages->open('farmer'), true) ? $wanted : 'en', 'farmer'),
            'groups' => collect($animals->of([$farmer->id])[$farmer->id] ?? [])->map(fn (array $one) => [
                ...$one, 'kind' => $kinds[$one['animals']]->toPage(), 'called' => $one['name'] ?? $kinds[$one['animals']]->name[$wanted] ?? $kinds[$one['animals']]->name['en'],
            ]),
            // Everybody in the ward who keeps such animals must know, not only the farms that have deaths.
            'alarms' => Alarm::query()->whereNull('closed_at')->where('area_id', $farmer->area_id)->pluck('about'),
            'said' => $request->session()->get('said'), 'today' => today()->toDateString(),
        ]);
    }

    public function day(Request $request, AnimalsController $office, Group $group): RedirectResponse
    {
        $this->own($request, $group);
        $request->merge(['day' => today()->toDateString()]);

        return back()->with('said', $office->keepDay($request, $group));
    }

    public function problem(Request $request, AnimalsController $office, Group $group, Pictures $pictures): RedirectResponse
    {
        $this->own($request, $group);
        $office->keepProblem($request, $group, $pictures);

        return back();
    }

    private function own(Request $request, Group $group): void
    {
        abort_if($group->farmer_id !== $this->mine($request)->id || $group->ended_on !== null, 404);
    }

    private function mine(Request $request): Farmer
    {
        return Farmer::query()->here()->where('user_id', $request->user()->id)->firstOrFail();
    }
}
