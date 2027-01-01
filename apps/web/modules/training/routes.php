<?php

use Illuminate\Support\Facades\Route;
use Modules\Training\AdviceController;
use Modules\Training\DaysController;
use Modules\Training\LessonsController;
use Modules\Training\MineController;

// Everybody may check if a certificate is real.
Route::get('/certificate/{number}', [MineController::class, 'check'])->where('number', '[Cc]-[2-9A-Za-z]{4}-[2-9A-Za-z]{4}')->middleware('throttle:60,1');

Route::middleware('auth')->whereUuid(['lesson', 'farmer'])->group(function (): void {
    Route::get('/my/lessons', [MineController::class, 'index']);
    Route::get('/my/lessons/{lesson}', [MineController::class, 'show']);
    Route::post('/my/lessons/{lesson}', [MineController::class, 'answer'])->middleware('throttle:60,1');
    Route::get('/my/lessons/{lesson}/certificate', [MineController::class, 'certificate']);
    Route::get('/hq/farmers/{farmer}/certificates/{lesson}', [MineController::class, 'print'])->middleware('may:farmers.see');
});

Route::middleware('auth')->prefix('hq/training')->whereUuid(['lesson', 'day', 'advice'])->group(function (): void {
    Route::middleware('may:lessons.manage')->group(function (): void {
        Route::get('/lessons/new', [LessonsController::class, 'create']);
        Route::post('/lessons', [LessonsController::class, 'store']);
        Route::post('/start', [LessonsController::class, 'addStart']);
        Route::get('/lessons/{lesson}/edit', [LessonsController::class, 'edit']);
        Route::put('/lessons/{lesson}', [LessonsController::class, 'update']);
        Route::put('/lessons/{lesson}/open', [LessonsController::class, 'open']);
        Route::post('/lessons/{lesson}/files', [LessonsController::class, 'keepFile'])->middleware('throttle:60,1');
        Route::delete('/lessons/{lesson}/files', [LessonsController::class, 'eraseFile']);
        Route::get('/advice', [AdviceController::class, 'index']);
        Route::post('/advice', [AdviceController::class, 'store']);
        Route::put('/advice/{advice}', [AdviceController::class, 'update']);
        Route::put('/advice/{advice}/open', [AdviceController::class, 'open']);
    });
    Route::middleware('may:lessons.manage,training.write,farmers.see')->group(function (): void {
        Route::get('/lessons', [LessonsController::class, 'index']);
        Route::get('/lessons/{lesson}', [LessonsController::class, 'show']);
    });
    Route::middleware('may:training.write')->group(function (): void {
        Route::get('/days/new', [DaysController::class, 'create']);
        Route::post('/days', [DaysController::class, 'store']);
        Route::post('/days/{day}/came', [DaysController::class, 'came']);
        Route::put('/days/{day}/done', [DaysController::class, 'finish']);
        Route::post('/days/{day}/cancel', [DaysController::class, 'cancel']);
    });
    Route::middleware('may:farmers.see,training.write')->group(function (): void {
        Route::get('/', [DaysController::class, 'index']);
        Route::get('/need/{lesson}', [DaysController::class, 'need']);
        Route::get('/days/{day}', [DaysController::class, 'show']);
    });
});
