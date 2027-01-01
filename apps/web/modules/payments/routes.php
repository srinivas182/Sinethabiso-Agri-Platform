<?php

use Illuminate\Support\Facades\Route;
use Modules\Payments\FarmerMoneyController;
use Modules\Payments\MoneyController;
use Modules\Payments\Payment;

Route::middleware('auth')->whereUuid(['farmer', 'run', 'way', 'back'])->where(['payment' => Payment::PATTERN])->group(function (): void {
    Route::get('/my/money', [FarmerMoneyController::class, 'mine']);
    Route::post('/my/money/way', [FarmerMoneyController::class, 'setMine'])->middleware('throttle:10,60');
    Route::post('/my/money/way/{way}/stop', [FarmerMoneyController::class, 'notMe']);
    Route::post('/my/money/back/{back}', [FarmerMoneyController::class, 'say']);
    Route::post('/my/money/{payment}/question', [FarmerMoneyController::class, 'question'])->middleware('throttle:20,60');

    Route::get('/hq/farmers/{farmer}/money', [FarmerMoneyController::class, 'farm'])->middleware('may:farmers.write,jobs.give,payments.see');
    Route::post('/hq/farmers/{farmer}/money/way', [FarmerMoneyController::class, 'setWay'])->middleware('may:farmers.write');
    Route::post('/hq/farmers/{farmer}/money/back', [FarmerMoneyController::class, 'addBack'])->middleware('may:payments.prepare');

    Route::prefix('hq/money')->group(function (): void {
        Route::get('/numbers', [MoneyController::class, 'numbers'])->middleware('may:reports.see,payments.see');
        Route::get('/ways', [FarmerMoneyController::class, 'ward'])->middleware('may:jobs.give,payments.prepare');
        Route::post('/ways/{way}', [FarmerMoneyController::class, 'decide'])->middleware('may:jobs.give,payments.prepare');
        Route::get('/prices', [MoneyController::class, 'prices'])->middleware('may:payments.see,market.write');
        Route::post('/prices', [MoneyController::class, 'setPrice'])->middleware('may:payments.prepare,market.write');
        Route::post('/prices/decide', [MoneyController::class, 'decidePrice'])->middleware('may:payments.approve');
        Route::middleware('may:payments.see')->group(function (): void {
            Route::get('/', [MoneyController::class, 'index']);
            Route::get('/runs/{run}', [MoneyController::class, 'run']);
            Route::get('/questions', [MoneyController::class, 'questions']);
            Route::get('/slips/{payment}', [MoneyController::class, 'slip']);
        });
        Route::middleware('may:payments.prepare')->group(function (): void {
            Route::post('/runs', [MoneyController::class, 'start']);
            Route::post('/runs/{run}/ask', [MoneyController::class, 'ask']);
            Route::post('/runs/{run}/drop', [MoneyController::class, 'drop']);
            Route::post('/runs/{run}/arrived', [MoneyController::class, 'arrived']);
            Route::post('/runs/{run}/again', [MoneyController::class, 'again']);
            Route::post('/runs/{run}/file', [MoneyController::class, 'file'])->middleware('throttle:10,10');
            Route::post('/slips/{payment}/out', [MoneyController::class, 'takeOut']);
            Route::post('/slips/{payment}/fail', [MoneyController::class, 'fail']);
            Route::post('/slips/{payment}/answer', [MoneyController::class, 'answer']);
            Route::post('/back/{back}/stop', [FarmerMoneyController::class, 'stopBack']);
        });
        Route::middleware('may:payments.approve')->group(function (): void {
            Route::post('/runs/{run}/agree', [MoneyController::class, 'agree'])->middleware('throttle:10,10');
            Route::post('/runs/{run}/back', [MoneyController::class, 'back']);
        });
    });
});
