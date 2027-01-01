<?php

use Illuminate\Support\Facades\Route;
use Modules\Dashboards\FarmsController;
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
        Route::get('/today/{area}/table.csv', [TodayController::class, 'table']);
        Route::get('/today/{area}/wall', [TodayController::class, 'wall']);
    });
    Route::middleware('may:jobs.give')->group(function (): void {
        Route::get('/wards/{area}/farms', [FarmsController::class, 'index']);
        Route::get('/farms/{farmer}', [FarmsController::class, 'show'])->whereUuid('farmer');
        Route::post('/farms/{farmer}/name', [FarmsController::class, 'name'])->whereUuid('farmer')->middleware('throttle:30,60');
    });
    Route::middleware('may:goals.manage')->group(function (): void {
        Route::get('/goals', [GoalsController::class, 'index']);
        Route::put('/goals', [GoalsController::class, 'goals']);
        Route::post('/goals/plans/{area}', [GoalsController::class, 'plan']);
        Route::delete('/goals/plans/{plan}', [GoalsController::class, 'erase']);
    });
});
