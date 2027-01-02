<?php

namespace Modules\Partners;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** The door for computers: the key, the limit, and a line in the list for every call. */
class KnowPartner
{
    public function handle(Request $request, Closure $next, string $may = ''): Response
    {
        $address = 'partner-wrong:'.sha1((string) $request->ip());
        if (RateLimiter::tooManyAttempts($address, 30)) {
            return self::no(429, 'Too many wrong keys. Wait ten minutes.');
        }
        $partner = Partners::find((string) $request->bearerToken());
        if ($partner === null) {
            RateLimiter::hit($address, 600);

            return self::no(401, 'This key does not work. Send it as: Authorization: Bearer tsh_...');
        }
        $request->attributes->set('partner', $partner);
        $request->attributes->set('partner.start', hrtime(true));
        $left = RateLimiter::remaining($key = "partner:{$partner->id}", $partner->a_minute);
        if ($left < 1) {
            $answer = self::no(429, "More than {$partner->a_minute} calls in a minute. Wait, and ask less often.");
            $answer->headers->set('Retry-After', (string) RateLimiter::availableIn($key));

            return $answer;
        }
        RateLimiter::hit($key, 60);
        if ($may !== '' && ! in_array($may, $partner->may, true)) {
            return self::no(403, "This key may not do this: {$may}.");
        }
        $answer = $next($request);
        $answer->headers->set('X-RateLimit-Limit', (string) $partner->a_minute);
        $answer->headers->set('X-RateLimit-Remaining', (string) max(0, $left - 1));

        return $answer;
    }

    /** After the answer went out, so that nobody waits for our list. */
    public function terminate(Request $request, Response $response): void
    {
        $partner = $request->attributes->get('partner');
        if (! $partner instanceof Partner) {
            return;
        }
        $said = $response->getStatusCode() >= 400 && $response instanceof JsonResponse ? ((array) $response->getData(true))['message'] ?? null : null;
        DB::table('partner_calls')->insert(['id' => Str::uuid7()->toString(), 'partner_id' => $partner->id, 'method' => $request->method(), 'path' => Str::limit(Str::after($request->path(), 'api/v1/partner'), 117), 'status' => $response->getStatusCode(), 'ms' => intdiv(hrtime(true) - (int) $request->attributes->get('partner.start'), 1_000_000), 'said' => $said === null ? null : Str::limit((string) $said, 157), 'created_at' => now()]);
        if ($partner->last_at === null || $partner->last_at->lt(now()->subMinute())) {
            DB::table('partners')->where('id', $partner->id)->update(['last_at' => now()]);
        }
    }

    public static function no(int $status, string $message): JsonResponse
    {
        return new JsonResponse(['message' => $message], $status);
    }
}
