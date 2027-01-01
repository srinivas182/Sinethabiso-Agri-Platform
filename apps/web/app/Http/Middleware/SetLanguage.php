<?php

namespace App\Http\Middleware;

use App\Platform\Languages\Languages;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The choice of the person, then the cookie, then the language of the browser. Otherwise English. */
class SetLanguage
{
    public function handle(Request $request, Closure $next): Response
    {
        $known = array_keys(Languages::NAMES);
        $wanted = $request->user()->language ?? $request->cookie('language') ?? $request->getPreferredLanguage(['en', ...$known]);
        $request->attributes->set('language', in_array($wanted, $known, true) ? $wanted : 'en');

        return $next($request);
    }
}
