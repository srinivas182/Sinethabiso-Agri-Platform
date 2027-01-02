<?php

namespace App\Http\Middleware;

use App\Platform\People\Access;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Ends a session at once when a person is blocked or signed out everywhere, and asks for the second step. */
class KeepSafe
{
    /** After so many hours a person signs in again, also when the page was used all the time. Shorter for who can move money or change rights. */
    private const HOURS = ['strong' => 12, 'all' => 24 * 30];

    private const OPEN = ['second-step', 'second-step/*', 'sign-out', 'language', 'voice/*', 'brand/*'];

    public function __construct(private readonly Access $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $person = $request->user();
        if ($person === null) {
            return $next($request);
        }
        $out = $person->signed_out_at !== null && $request->session()->get('signed_in_at', 0) <= $person->signed_out_at->getTimestamp();
        $since = $request->session()->get('signed_in_at');
        if ($since === null) {
            // Nobody gets a session without an end.
            $request->session()->put('signed_in_at', $since = now()->getTimestamp());
        }
        $old = now()->getTimestamp() - (int) $since > 3600 * self::HOURS[$this->access->needsSecondStep($person) ? 'strong' : 'all'];
        if ($person->blocked_at !== null || $out || $old) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/sign-in');
        }
        if (config('tshala.second_step') && $person->second_step_at === null && ! $request->is(self::OPEN) && $this->access->needsSecondStep($person)) {
            return redirect('/second-step');
        }

        return $next($request);
    }
}
