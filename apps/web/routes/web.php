<?php

use App\Http\Controllers\BrandController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\IntegrationsController;
use App\Http\Controllers\LanguagesController;
use App\Http\Controllers\LookController;
use App\Http\Controllers\ModulesController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\SignInController;
use App\Http\Middleware\EnsureOwner;
use App\Platform\FrontPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (Request $request, FrontPage $front) => $front->show($request))->name('home');
Route::post('/language', [LanguagesController::class, 'choose'])->middleware('throttle:60,1');
Route::get('/voice/{file}', [LanguagesController::class, 'voice'])->where('file', '[0-9a-f-]{36}\.(m4a|webm|ogg|mp3)');
Route::get('/brand/{file}', [BrandController::class, 'logo'])->where('file', '[0-9a-f-]{36}\.png');

Route::middleware('guest')->group(function (): void {
    Route::get('/sign-in', [SignInController::class, 'show'])->name('login');
    Route::post('/sign-in', [SignInController::class, 'store']);
});
Route::post('/sign-out', [SignInController::class, 'destroy'])->middleware('auth');

Route::middleware(['auth', EnsureOwner::class])->prefix('hq')->group(function (): void {
    Route::get('/', OverviewController::class);
    Route::get('/modules', [ModulesController::class, 'index']);
    Route::put('/modules/{key}', [ModulesController::class, 'update']);
    Route::get('/integrations', [IntegrationsController::class, 'index']);
    Route::put('/integrations/{key}', [IntegrationsController::class, 'update']);
    Route::post('/integrations/{key}/test', [IntegrationsController::class, 'test'])->middleware('throttle:10,1');
    Route::delete('/integrations/{key}', [IntegrationsController::class, 'destroy']);
    Route::get('/brand', [BrandController::class, 'show']);
    Route::post('/brand', [BrandController::class, 'update']);
    Route::get('/look', LookController::class);
    Route::get('/languages', [LanguagesController::class, 'index']);
    Route::get('/languages/{language}/{group}', [LanguagesController::class, 'show']);
    Route::put('/languages/{language}/{group}/open', [LanguagesController::class, 'open']);
    Route::put('/languages/{language}', [LanguagesController::class, 'write']);
    Route::post('/languages/{language}/voice', [LanguagesController::class, 'record']);
    Route::delete('/languages/{language}/voice', [LanguagesController::class, 'erase']);
    Route::get('/health', [HealthController::class, 'show']);
});
