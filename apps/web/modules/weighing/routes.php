<?php

use Illuminate\Support\Facades\Route;
use Modules\Weighing\GradeController;
use Modules\Weighing\LotsController;
use Modules\Weighing\MineController;
use Modules\Weighing\OfficeController;
use Modules\Weighing\Weighing;

Route::pattern('slip', Weighing::PATTERN);
Route::pattern('lot', '[Ll]'.Weighing::PATTERN);

// Everybody may check if a slip or a load is real. Nobody sees whose it is.
Route::get('/slip/{number}', [MineController::class, 'check'])->where('number', '[Ll]?'.Weighing::PATTERN)->middleware('throttle:60,1');

Route::middleware('auth')->whereUuid(['change', 'point'])->group(function (): void {
    Route::get('/my/slips', [MineController::class, 'index']);
    Route::post('/my/slips/{slip}/question', [MineController::class, 'question'])->middleware('throttle:10,1');

    // Also the farmer sees why her food was refused.
    Route::get('/hq/weighing/slips/{slip}/photo', [GradeController::class, 'photo']);

    Route::prefix('hq/weighing')->group(function (): void {
        Route::middleware('may:weights.grade')->group(function (): void {
            Route::get('/grade', [GradeController::class, 'index']);
            Route::post('/grade/{slip}', [GradeController::class, 'store']);
        });
        Route::middleware('may:weights.write')->group(function (): void {
            Route::get('/new', [OfficeController::class, 'create']);
            Route::get('/farmers', [OfficeController::class, 'farmers'])->middleware('throttle:120,1');
            Route::post('/', [OfficeController::class, 'store']);
        });
        Route::middleware('may:farmers.see,weights.write,weights.correct')->group(function (): void {
            Route::get('/', [OfficeController::class, 'index']);
            Route::get('/slips', [OfficeController::class, 'slips']);
            Route::get('/slips/{slip}', [OfficeController::class, 'show']);
            Route::get('/loads', [LotsController::class, 'index']);
            Route::get('/loads/{lot}', [LotsController::class, 'show']);
        });
        Route::middleware('may:weights.write,weights.correct')->group(function (): void {
            Route::post('/slips/{slip}/change', [OfficeController::class, 'ask']);
            Route::post('/loads', [LotsController::class, 'store']);
        });
        Route::middleware('may:weights.correct')->group(function (): void {
            Route::post('/changes/{change}', [OfficeController::class, 'decide']);
            Route::post('/points', [OfficeController::class, 'addPoint']);
            Route::delete('/points/{point}', [OfficeController::class, 'closePoint']);
        });
    });
});
