<?php

namespace App\Http\Middleware;

use App\Platform\Health\Watch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Counts pages and slow pages, after the answer went out. */
class WatchPages
{
    public function __construct(private readonly Watch $watch) {}

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('watch.start', hrtime(true));

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $start = $request->attributes->get('watch.start');
        if (is_int($start)) {
            // The pattern of the address, like "hq/farmers/{farmer}", so that no id is kept.
            $this->watch->page($request->method().' /'.ltrim((string) $request->route()?->uri(), '/'), (hrtime(true) - $start) / 1e6);
        }
    }
}
