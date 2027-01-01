<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession as Base;
use Symfony\Component\HttpFoundation\Response;

/**
 * A page shows twenty photos, and each is a request with the session of the person. Each used to save that
 * session again, as it was at its own start. A slow photo so erased the message of a form that was sent in
 * the meantime. Now a photo or a film reads the session and never writes it.
 */
class StartSession extends Base
{
    private const ONLY_READ = 'session.only-read';

    /** @return mixed */
    protected function handleStatefulRequest(Request $request, $session, Closure $next)
    {
        return parent::handleStatefulRequest($request, $session, function (Request $request) use ($next) {
            $response = $next($request);
            $type = $response instanceof Response ? (string) $response->headers->get('Content-Type') : '';
            $request->attributes->set(self::ONLY_READ, $request->isMethod('GET') && preg_match('#^(image|audio|video)/#', $type) === 1);

            return $response;
        });
    }

    /** @param Request $request */
    protected function saveSession($request): void
    {
        if ($request->attributes->get(self::ONLY_READ) !== true) {
            parent::saveSession($request);
        }
    }
}
