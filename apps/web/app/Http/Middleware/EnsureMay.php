<?php

namespace App\Http\Middleware;

use App\Platform\People\Access;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** "may:people.see": the person may do this somewhere. Where exactly, the page itself checks. */
class EnsureMay
{
    public function __construct(private readonly Access $access) {}

    public function handle(Request $request, Closure $next, string $ability): Response
    {
        abort_unless($request->user() !== null && $this->access->may($request->user(), $ability), 403);

        return $next($request);
    }
}
