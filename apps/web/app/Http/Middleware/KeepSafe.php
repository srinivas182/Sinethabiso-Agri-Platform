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
    private const OPEN = ['second-step', 'second-step/*', 'sign-out', 'language', 'voice/*', 'brand/*'];

    public function __construct(private readonly Access $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $person = $request->user();
        if ($person === null) {
            return $next($request);
        }
        $out = $person->signed_out_at !== null && $request->session()->get('signed_in_at', 0) <= $person->signed_out_at->getTimestamp();
        if ($person->blocked_at !== null || $out) {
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
