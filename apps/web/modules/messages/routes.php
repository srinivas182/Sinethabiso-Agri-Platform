<?php

use Illuminate\Support\Facades\Route;
use Modules\Messages\HookController;
use Modules\Messages\MessagesController;

// The service has no session and no page before it.
Route::post('/hooks/sms/{secret}', HookController::class)->where('secret', '[A-Za-z0-9]{48}')->withoutMiddleware('web')->middleware('throttle:3000,1');

Route::middleware('auth')->prefix('hq/messages')->whereUuid(['message', 'reply'])->group(function (): void {
    Route::middleware('may:messages.manage,integrations.manage')->get('/setup', [MessagesController::class, 'setup']);
    Route::middleware('may:messages.manage')->put('/setup', [MessagesController::class, 'save']);
    Route::middleware('may:integrations.manage')->post('/listen', [MessagesController::class, 'listen']);
    Route::middleware('may:messages.write')->group(function (): void {
        Route::get('/', [MessagesController::class, 'index']);
        Route::get('/new', [MessagesController::class, 'create']);
        Route::post('/look', [MessagesController::class, 'look'])->middleware('throttle:120,1');
        Route::post('/', [MessagesController::class, 'store'])->middleware('throttle:20,1');
        Route::get('/{message}', [MessagesController::class, 'show']);
        Route::post('/{message}/check', [MessagesController::class, 'check']);
        Route::post('/{message}/stop', [MessagesController::class, 'stop']);
        Route::post('/{message}/go-on', [MessagesController::class, 'goOn']);
        Route::post('/replies/{reply}/done', [MessagesController::class, 'answered']);
    });
});
