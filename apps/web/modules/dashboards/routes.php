<?php

use Illuminate\Support\Facades\Route;
use Modules\Dashboards\GoalsController;
use Modules\Dashboards\TodayController;
use Modules\Dashboards\WardsController;

Route::middleware('auth')->prefix('hq')->whereUuid(['area', 'plan'])->group(function (): void {
    Route::middleware('may:reports.see')->group(function (): void {
        Route::get('/wards', [WardsController::class, 'index']);
        Route::get('/wards/{area}', [WardsController::class, 'show']);
        Route::get('/wards/{area}/map', [WardsController::class, 'map']);
        Route::get('/today', [TodayController::class, 'home']);
        Route::get('/today/{area}', [TodayController::class, 'show']);
        Route::get('/today/{area}/report', [TodayController::class, 'report']);
        Route::get('/today/{area}/wall', [TodayController::class, 'wall']);
    });
    Route::middleware('may:goals.manage')->group(function (): void {
        Route::get('/goals', [GoalsController::class, 'index']);
        Route::put('/goals', [GoalsController::class, 'goals']);
        Route::post('/goals/plans/{area}', [GoalsController::class, 'plan']);
        Route::delete('/goals/plans/{plan}', [GoalsController::class, 'erase']);
    });
});
