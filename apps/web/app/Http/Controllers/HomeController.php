<?php

namespace App\Http\Controllers;

use App\Platform\Languages\Languages;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Access;
use App\Platform\People\Assignment;
use App\Platform\People\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The first page after the sign-in. Later sprints fill it with the work of each role. */
class HomeController
{
    public function __invoke(Request $request, Access $access, Roles $roles, Languages $languages): Response|RedirectResponse
    {
        $person = $request->user();
        if ($access->may($person, 'modules.manage')) {
            return redirect('/hq');
        }
        // A buyer comes to buy, and not to an office.
        if ($access->abilities($person) === ['market.buy'] && app(ModuleManager::class)->isOn('market')) {
            return redirect('/shop');
        }
        // A funder comes for the results, and for nothing else.
        if ($access->abilities($person) === ['results.see'] && app(ModuleManager::class)->isOn('funders')) {
            return redirect('/results');
        }

        return Inertia::render('Home', [
            'roles' => $access->of($person)->map(fn (Assignment $one) => [
                'id' => $one->id,
                'role' => $roles->find($one->role)?->toPage(),
                'area' => $one->area->name,
                'level' => $one->area->level,
                'until' => $one->ends_on?->toDateString(),
            ])->values(),
            'words' => array_map(fn (array $ability) => $ability[1], Roles::ABILITIES),
            'pack' => $languages->pack(in_array($person->language, $languages->open('farmer'), true) ? $person->language : 'en', 'farmer'),
        ]);
    }
}
