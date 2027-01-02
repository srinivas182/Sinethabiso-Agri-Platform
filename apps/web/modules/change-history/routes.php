<?php

use Illuminate\Support\Facades\Route;
use Modules\ChangeHistory\ChangeHistoryController;

Route::middleware(['auth', 'may:history.see'])->prefix('hq/history')->group(function (): void {
    Route::get('/', [ChangeHistoryController::class, 'index']);
    Route::post('/check', [ChangeHistoryController::class, 'check'])->middleware('throttle:5,10');
    Route::post('/known', [ChangeHistoryController::class, 'known'])->middleware('throttle:30,1');
    Route::get('/export', [ChangeHistoryController::class, 'export'])->middleware('throttle:10,10');
});
