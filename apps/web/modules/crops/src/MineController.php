<?php

namespace Modules\Crops;

use App\Platform\Languages\Languages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;
use Modules\Farmers\Pictures;

/** The farmer herself: what grows, when it is ready, and two buttons. */
class MineController
{
    public function show(Request $request, Farm $farm, Languages $languages): Response
    {
        $farmer = $this->mine($request);
        $wanted = $request->user()->language;
        $crops = Crop::all()->keyBy('id');

        return Inertia::render('crops/Mine', [
            'pack' => $languages->pack(in_array($wanted, $languages->open('farmer'), true) ? $wanted : 'en', 'farmer'),
            'plantings' => collect($farm->of([$farmer->id])[$farmer->id]['plantings'] ?? [])->map(fn (array $one) => [
                ...$one, 'picture' => $crops[$one['crop']]->picture, 'name' => $crops[$one['crop']]->name[$wanted] ?? $crops[$one['crop']]->name['en'], 'tree' => $crops[$one['crop']]->isTree(),
            ]),
            'kinds' => Problem::KINDS, 'today' => today()->toDateString(),
        ]);
    }

    public function harvest(Request $request, Farm $farm, Planting $planting): RedirectResponse
    {
        $this->own($request, $planting);
        $data = $request->validate(['kg' => Answers::rules('harvest')['kg']], Answers::SAY);
        $farm->harvest($request->user(), $planting, (float) $data['kg'], today());

        return back();
    }

    public function problem(Request $request, FarmController $office, Planting $planting, Pictures $pictures): RedirectResponse
    {
        $this->own($request, $planting);
        $office->keepProblem($request, $planting, $pictures);

        return back();
    }

    private function own(Request $request, Planting $planting): void
    {
        abort_if($planting->farmer_id !== $this->mine($request)->id || $planting->ended_on !== null, 404);
    }

    private function mine(Request $request): Farmer
    {
        return Farmer::query()->here()->where('user_id', $request->user()->id)->firstOrFail();
    }
}
