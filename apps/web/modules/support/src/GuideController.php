<?php

namespace Modules\Support;

use App\Platform\People\Access;
use App\Platform\People\Assignment;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** One page with pictures for each kind of work, to print and to take along. */
class GuideController
{
    public function show(Request $request, Access $access): Response
    {
        $all = json_decode((string) file_get_contents(dirname(__DIR__).'/content/guides.json'), true, flags: JSON_THROW_ON_ERROR);
        $me = $request->user();
        $roles = [...$access->of($me)->map(fn (Assignment $one): string => $one->role)->all(), ...($me->is_owner ? ['platform-hq'] : [])];
        $own = array_values(array_filter($all['guides'], fn (array $one): bool => array_intersect($one['roles'], $roles) !== []));
        $asked = $request->query('for');

        return Inertia::render('support/Guides', [
            'guides' => array_map(fn (array $one): array => ['key' => $one['key'], 'name' => $one['name'], 'first' => $one['first'], 'never' => $one['never'], 'steps' => array_map(fn (array $step): array => ['picture' => $step[0], 'text' => $step[1]], $one['steps'])], $all['guides']),
            'day' => array_map(fn (array $one): array => ['picture' => $one[0], 'name' => $one[1], 'text' => $one[2]], $all['day']),
            'open' => $asked === 'day' ? 'day' : (in_array($asked, array_column($all['guides'], 'key'), true) ? $asked : ($own[0]['key'] ?? 'farmer')),
        ]);
    }
}
