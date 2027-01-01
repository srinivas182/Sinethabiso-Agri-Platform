<?php

use Illuminate\Support\Facades\Route;
use Modules\Budgets\AccountsController;
use Modules\Budgets\BudgetsController;
use Modules\Budgets\CostsController;

Route::middleware('auth')->prefix('hq')->whereUuid(['cost', 'account', 'line', 'move', 'income', 'budget'])->group(function (): void {
    Route::prefix('costs')->group(function (): void {
        Route::middleware('may:costs.write,costs.agree,payments.see')->group(function (): void {
            Route::get('/', [CostsController::class, 'index']);
            Route::get('/{cost}/photo', [CostsController::class, 'photo']);
        });
        Route::middleware('may:costs.write')->group(function (): void {
            Route::get('/left', [CostsController::class, 'left']);
            Route::post('/', [CostsController::class, 'store'])->middleware('throttle:60,10');
        });
        Route::post('/limits', [CostsController::class, 'limits'])->middleware('may:payments.approve');
        Route::post('/{cost}/decide', [CostsController::class, 'decide'])->middleware('may:costs.agree,payments.approve');
        Route::post('/{cost}/back', [CostsController::class, 'destroy'])->middleware('may:costs.write,accounts.manage');
    });
    Route::get('/budgets', [BudgetsController::class, 'index'])->middleware('may:reports.see,payments.see');
    Route::post('/budgets', [BudgetsController::class, 'store'])->middleware('may:accounts.manage');
    Route::post('/budgets/{budget}', [BudgetsController::class, 'decide'])->middleware('may:payments.approve');
    Route::get('/accounts/report', [BudgetsController::class, 'report'])->middleware('may:reports.see,payments.see');
    Route::prefix('accounts')->middleware('may:payments.see')->group(function (): void {
        Route::get('/', [AccountsController::class, 'index']);
        Route::get('/bank', [AccountsController::class, 'bank']);
        Route::get('/income', [AccountsController::class, 'income']);
        Route::get('/income/{income}', [AccountsController::class, 'receipt']);
        Route::get('/months', [AccountsController::class, 'months']);
        Route::get('/export', [AccountsController::class, 'export']);
        Route::middleware('may:accounts.manage')->group(function (): void {
            Route::post('/moves', [AccountsController::class, 'move']);
            Route::post('/bank', [AccountsController::class, 'addAccount']);
            Route::post('/bank/{account}', [AccountsController::class, 'bring'])->middleware('throttle:30,10');
            Route::post('/lines/{line}/{do}', [AccountsController::class, 'line'])->whereIn('do', ['match', 'fee', 'putback', 'income', 'loosen', 'note']);
            Route::post('/income', [AccountsController::class, 'addIncome']);
            Route::post('/income/{income}/back', [AccountsController::class, 'dropIncome']);
            Route::post('/months', [AccountsController::class, 'askMonth']);
        });
        Route::middleware('may:payments.approve')->group(function (): void {
            Route::post('/moves/{move}', [AccountsController::class, 'decideMove'])->middleware('throttle:10,10');
            Route::post('/months/decide', [AccountsController::class, 'decideMonth']);
        });
    });
});
