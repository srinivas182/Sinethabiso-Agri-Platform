<?php

use Illuminate\Support\Facades\Route;
use Modules\Dashboards\WardsController;

Route::middleware(['auth', 'may:reports.see'])->prefix('hq/wards')->whereUuid('area')->group(function (): void {
    Route::get('/', [WardsController::class, 'index']);
    Route::get('/{area}', [WardsController::class, 'show']);
    Route::get('/{area}/map', [WardsController::class, 'map']);
});
