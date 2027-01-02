<?php

use App\Http\Controllers\HealthController;
use App\Http\Middleware\EnsureMay;
use App\Http\Middleware\EnsureModuleIsOn;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\KeepSafe;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLanguage;
use App\Http\Middleware\StartSession;
use App\Http\Middleware\WatchPages;
use App\Platform\Field\SaysNo;
use App\Platform\Health\Watch;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Without session or cookies, so it still answers when Redis is down.
        then: fn () => Route::get('/status', [HealthController::class, 'status']),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->append(WatchPages::class);
        $middleware->web(append: [SetLanguage::class, KeepSafe::class, HandleInertiaRequests::class], replace: [Illuminate\Session\Middleware\StartSession::class => StartSession::class]);
        $middleware->alias(['module' => EnsureModuleIsOn::class, 'may' => EnsureMay::class]);
        $middleware->redirectUsersTo('/home');
        // Only our own proxy in front of the containers may say who the visitor is.
        $middleware->trustProxies(at: array_filter(explode(',', (string) env('TRUSTED_PROXIES', ''))));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->report(fn (Throwable $fault) => app(Watch::class)->fault($fault));
        // A "no" from deep inside is an answer for the person, and not a fault of the program.
        $exceptions->dontReport([SaysNo::class]);
        $exceptions->render(fn (SaysNo $no, Request $request) => $request->expectsJson() ? response()->json(['message' => $no->getMessage()], 422) : back()->withErrors(['work' => $no->getMessage()]));
        $exceptions->respond(function (Response $response, Throwable $error, Request $request) {
            $status = $response->getStatusCode();
            if ($status === 419) {
                return back()->with('notice', 'You were away for a while. Please do it again');
            }
            if ($request->expectsJson() || config('app.debug') && $status === 500 || ! in_array($status, [403, 404, 429, 500, 503], true)) {
                return $response;
            }

            return Inertia::render('Problem', ['status' => $status])->toResponse($request)->setStatusCode($status);
        });
    })->create();
