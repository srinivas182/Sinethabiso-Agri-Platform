<?php

use Illuminate\Support\Facades\Route;
use Modules\Visits\JobsController;
use Modules\Visits\VisitsController;

Route::middleware('auth')->prefix('hq')->whereUuid(['farmer', 'area', 'task'])->group(function (): void {
    Route::get('/visits', [VisitsController::class, 'index'])->middleware('may:farmers.see');
    Route::post('/farmers/{farmer}/visits', [VisitsController::class, 'store'])->middleware('may:farmers.write');

    Route::get('/jobs', [JobsController::class, 'index']);
    Route::post('/jobs/{task}/done', [JobsController::class, 'done']);
    Route::middleware('may:people.manage')->group(function (): void {
        Route::get('/jobs/ward/{area}', [JobsController::class, 'ward'])->middleware('throttle:120,1');
        Route::post('/jobs/ward/{area}', [JobsController::class, 'store']);
        Route::post('/jobs/{task}/back', [JobsController::class, 'back']);
    });
});
