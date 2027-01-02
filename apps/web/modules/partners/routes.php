<?php

use Illuminate\Support\Facades\Route;
use Modules\Partners\GuideController;
use Modules\Partners\PartnersController;

// For who writes the other program. There is nothing secret in it.
Route::get('/partners', [GuideController::class, 'show'])->middleware('throttle:60,1');
Route::get('/partners/openapi.json', [GuideController::class, 'openapi'])->middleware('throttle:60,1');

Route::middleware(['auth', 'may:integrations.manage'])->prefix('hq/integrations/partners')->whereUuid(['partner', 'send'])->group(function (): void {
    Route::get('/', [PartnersController::class, 'index']);
    Route::post('/', [PartnersController::class, 'store'])->middleware('throttle:30,10');
    Route::get('/{partner}', [PartnersController::class, 'show']);
    Route::post('/{partner}/key', [PartnersController::class, 'key'])->middleware('throttle:10,10');
    Route::post('/{partner}/stop', [PartnersController::class, 'stop']);
    Route::post('/{partner}/hook', [PartnersController::class, 'hook'])->middleware('throttle:20,10');
    Route::delete('/{partner}/hook', [PartnersController::class, 'dropHook']);
    Route::post('/{partner}/sends/{send}', [PartnersController::class, 'again'])->middleware('throttle:30,1');
});
