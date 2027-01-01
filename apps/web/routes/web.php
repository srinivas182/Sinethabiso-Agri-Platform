<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\IntegrationsController;
use App\Http\Controllers\ModulesController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\SignInController;
use App\Http\Middleware\EnsureOwner;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/sign-in')->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/sign-in', [SignInController::class, 'show'])->name('login');
    Route::post('/sign-in', [SignInController::class, 'store'])->middleware('throttle:30,1');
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
    Route::get('/health', [HealthController::class, 'show']);
});
