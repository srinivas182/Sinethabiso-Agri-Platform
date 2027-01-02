<?php

namespace App\Http\Controllers;

use App\Platform\Health\Health;
use App\Platform\Health\Watch;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class HealthController
{
    public function show(Health $health, Watch $watch): Response
    {
        return Inertia::render('hq/Health', [
            'checks' => [...$health->checks(), ...$watch->checks()],
            'places' => $watch->places(),
            'version' => config('tshala.version'),
            'build' => config('tshala.build'),
        ]);
    }

    /** Open to everybody, so it says as little as possible. */
    public function status(Health $health): JsonResponse
    {
        $ok = $health->isServing();

        return response()->json(
            ['status' => $ok ? 'ok' : 'down', 'version' => config('tshala.version'), 'build' => config('tshala.build')],
            $ok ? 200 : 503,
        );
    }
}
