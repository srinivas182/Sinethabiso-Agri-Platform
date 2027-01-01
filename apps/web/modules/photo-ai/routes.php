<?php

use Illuminate\Support\Facades\Route;
use Modules\PhotoAi\PhotoAiController;

// Asked every few seconds by a page that waits. Without a session: else it could eat the message of a form on the same page.
Route::get('hq/photo-ai/waiting/{look}', [PhotoAiController::class, 'waiting'])->whereUuid('look')
    ->withoutMiddleware('web')->middleware(['signed:relative', 'throttle:120,1'])->name('photo-ai.waiting');

Route::middleware('auth')->prefix('hq/photo-ai')->whereUuid(['problem', 'look'])->group(function (): void {
    Route::middleware('may:crops.manage,integrations.manage')->group(function (): void {
        Route::get('/', [PhotoAiController::class, 'index']);
        Route::put('/limit', [PhotoAiController::class, 'limit']);
    });
    Route::middleware(['may:farmers.write', 'throttle:60,1'])->group(function (): void {
        Route::post('/ask/{problem}', [PhotoAiController::class, 'ask']);
        Route::post('/looks/{look}', [PhotoAiController::class, 'decide']);
    });
});
