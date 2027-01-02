<?php

use Illuminate\Support\Facades\Route;
use Modules\AiHelper\MineController;
use Modules\AiHelper\OfficeController;

Route::middleware('auth')->whereUuid(['question', 'answer'])->group(function (): void {
    Route::get('/my/ask', [MineController::class, 'index']);
    Route::post('/my/ask', [MineController::class, 'ask'])->middleware('throttle:20,1,ask');

    // For everybody who has a question of their own.
    Route::get('/ask/{question}', [MineController::class, 'look'])->middleware('throttle:120,1,ask-look');
    Route::post('/ask/{question}/helped', [MineController::class, 'helped'])->middleware('throttle:60,1,ask-helped');

    Route::middleware('may:reports.see,payments.see,farmers.write,lessons.manage,training.write')->group(function (): void {
        Route::get('/hq/ask', [OfficeController::class, 'ask']);
        Route::post('/hq/ask', [OfficeController::class, 'send'])->middleware('throttle:20,1,ask');
    });
    Route::prefix('hq/questions')->group(function (): void {
        Route::middleware('may:farmers.write,lessons.manage')->group(function (): void {
            Route::get('/', [OfficeController::class, 'questions']);
            Route::post('/{question}/reply', [OfficeController::class, 'reply']);
            Route::post('/{question}/pass', [OfficeController::class, 'pass']);
            Route::post('/{question}/keep', [OfficeController::class, 'keep']);
            Route::get('/answers', [OfficeController::class, 'answers']);
        });
        Route::put('/answers/{answer}', [OfficeController::class, 'change'])->middleware('may:lessons.manage');
        Route::get('/use', [OfficeController::class, 'use'])->middleware('may:lessons.manage,history.see,integrations.manage');
        Route::put('/use', [OfficeController::class, 'set'])->middleware('may:lessons.manage,integrations.manage');
    });
});
