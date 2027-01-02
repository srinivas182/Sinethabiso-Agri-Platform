<?php

namespace Modules\PlatformHq;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/** The door for the servers of customers. Each has its own key, and sees only its own release. */
class KnowCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        $address = 'care-wrong:'.sha1((string) $request->ip());
        if (RateLimiter::tooManyAttempts($address, 30)) {
            return new JsonResponse(['message' => 'Too many wrong keys. Wait ten minutes.'], 429);
        }
        $customer = Customer::where('token_hash', hash('sha256', (string) $request->bearerToken()))->where('state', '<>', 'stopped')->first();
        if ($customer === null) {
            RateLimiter::hit($address, 600);

            return new JsonResponse(['message' => 'This key does not work.'], 401);
        }
        $request->attributes->set('customer', $customer);

        return $next($request);
    }
}
