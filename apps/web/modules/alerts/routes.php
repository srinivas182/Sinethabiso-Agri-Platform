<?php

use Illuminate\Support\Facades\Route;
use Modules\Alerts\AlertsController;
use Modules\Alerts\ReportsController;

Route::middleware('auth')->prefix('hq')->whereUuid(['area', 'report', 'kept'])->group(function (): void {
    Route::get('/alerts', [AlertsController::class, 'index']);
    Route::put('/alerts', [AlertsController::class, 'choose']);
    Route::middleware('may:reports.see')->prefix('reports')->group(function (): void {
        Route::get('/', [ReportsController::class, 'index']);
        Route::get('/week/{area}', [ReportsController::class, 'week']);
        Route::post('/week/{area}', [ReportsController::class, 'send']);
        Route::post('/{report}/read', [ReportsController::class, 'read']);
        Route::get('/kept/{kept}', [ReportsController::class, 'kept']);
        Route::put('/orders/{area}', [ReportsController::class, 'order']);
        Route::get('/letter/{area}', [ReportsController::class, 'look']);
    });
});
