<?php

use Illuminate\Support\Facades\Route;
use Modules\Pilot\PilotController;
use Modules\Pilot\WeekController;

Route::middleware('auth')->group(function (): void {
    Route::get('/my/week', [WeekController::class, 'show']);
    Route::post('/my/week', [WeekController::class, 'store'])->middleware('throttle:30,1,week');
});
Route::middleware('auth')->prefix('hq/pilot')->whereUuid(['pilot', 'area'])->group(function (): void {
    Route::middleware('may:goals.manage,reports.see')->group(function (): void {
        Route::get('/', [PilotController::class, 'index']);
        Route::put('/{pilot}/wards/{area}/{step}', [PilotController::class, 'step'])->where('step', '[a-z]{3,12}');
    });
    Route::middleware('may:goals.manage')->group(function (): void {
        Route::post('/', [PilotController::class, 'store']);
        Route::put('/{pilot}/goals', [PilotController::class, 'goals']);
        Route::post('/{pilot}/start', [PilotController::class, 'start']);
        Route::post('/{pilot}/decide', [PilotController::class, 'decide']);
    });
});
