<?php

namespace App\Http\Middleware;

use App\Platform\People\Access;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** "may:people.see": the person may do this somewhere. With more than one, any of them is enough. Where exactly, the page itself checks. */
class EnsureMay
{
    public function __construct(private readonly Access $access) {}

    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $person = $request->user();
        abort_unless($person !== null && array_filter($abilities, fn (string $one) => $this->access->may($person, $one)) !== [], 403);

        return $next($request);
    }
}
