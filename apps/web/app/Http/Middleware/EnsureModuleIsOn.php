<?php

namespace App\Http\Middleware;

use App\Platform\Modules\ModuleManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModuleIsOn
{
    public function __construct(private readonly ModuleManager $modules) {}

    public function handle(Request $request, Closure $next, string $key): Response
    {
        abort_unless($this->modules->isOn($key), 404);

        return $next($request);
    }
}
