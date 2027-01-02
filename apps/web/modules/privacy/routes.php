<?php

use Illuminate\Support\Facades\Route;
use Modules\Privacy\MineController;
use Modules\Privacy\NoticeController;
use Modules\Privacy\OfficeController;

Route::get('/privacy', NoticeController::class)->middleware('throttle:60,1,privacy');

Route::middleware('auth')->whereUuid(['ask', 'farmer', 'breach'])->group(function (): void {
    Route::get('/my/data', [MineController::class, 'show']);
    Route::post('/my/data/file', [MineController::class, 'file'])->middleware('throttle:10,60,my-file');
    Route::post('/my/data', [MineController::class, 'ask'])->middleware('throttle:10,60,my-ask');
    Route::post('/my/data/{ask}/back', [MineController::class, 'takeBack']);

    Route::middleware('may:farmers.write')->group(function (): void {
        Route::get('/hq/farmers/{farmer}/rights', [OfficeController::class, 'farmer']);
        Route::post('/hq/farmers/{farmer}/rights', [OfficeController::class, 'askFor']);
        Route::post('/hq/farmers/{farmer}/paper', [OfficeController::class, 'paper'])->middleware('throttle:60,60,paper');
    });
    Route::prefix('hq/privacy')->group(function (): void {
        Route::middleware('may:privacy.manage,farmers.write')->group(function (): void {
            Route::get('/', [OfficeController::class, 'index']);
            Route::get('/{ask}', [OfficeController::class, 'show']);
            Route::post('/{ask}', [OfficeController::class, 'answer']);
        });
        Route::middleware('may:privacy.manage')->group(function (): void {
            Route::get('/outside', [OfficeController::class, 'outside']);
            Route::put('/words', [OfficeController::class, 'words']);
            Route::put('/officer', [OfficeController::class, 'officer']);
            Route::get('/breaches', [OfficeController::class, 'breaches']);
            Route::post('/breaches', [OfficeController::class, 'addBreach']);
            Route::get('/breaches/{breach}', [OfficeController::class, 'breach']);
            Route::post('/breaches/{breach}/{step}', [OfficeController::class, 'step']);
        });
    });
});
