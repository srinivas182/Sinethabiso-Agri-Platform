<?php

use App\Http\Middleware\EnsureOwner;
use Illuminate\Support\Facades\Route;
use Modules\Landing\DemoRequestsController;
use Modules\Landing\LandingController;

Route::post('/demo', [LandingController::class, 'ask'])->middleware('throttle:60,1');
Route::middleware(['auth', EnsureOwner::class])->prefix('hq/demo-requests')->group(function (): void {
    Route::get('/', [DemoRequestsController::class, 'index']);
    Route::put('/{demoRequest}', [DemoRequestsController::class, 'update'])->whereUuid('demoRequest');
});
