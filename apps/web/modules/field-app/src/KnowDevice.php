<?php

namespace Modules\FieldApp;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Who is calling? A token that only this phone has. We keep its hash. */
class KnowDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->bearerToken();
        $device = $token === '' ? null : Device::with('user')->where('token_hash', hash('sha256', $token))->first();
        if ($device === null) {
            return new JsonResponse(['message' => 'Please sign in again.', 'erase' => false], 401);
        }
        if ($device->mustErase()) {
            $device->update(['erased_at' => $device->erased_at ?? now()]);

            return new JsonResponse(['message' => 'This phone may not be used any more.', 'erase' => true], 401);
        }
        // Once in five minutes is enough, and saves a write on each request.
        if ($device->seen_at === null || $device->seen_at->lt(now()->subMinutes(5))) {
            $device->update(['seen_at' => now(), 'app_version' => mb_substr((string) $request->header('X-App-Version'), 0, 20) ?: $device->app_version]);
        }
        Auth::setUser($device->user);
        $request->setUserResolver(fn () => $device->user);
        $request->attributes->set('device', $device);

        return $next($request);
    }
}
