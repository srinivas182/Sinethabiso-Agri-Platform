<?php

use Illuminate\Support\Facades\Route;
use Modules\PlatformHq\CustomersController;
use Modules\PlatformHq\InstallController;
use Modules\PlatformHq\ReleasesController;

Route::get('/install/{code}', InstallController::class)->where('code', '[A-Za-z0-9]{40}')->middleware('throttle:20,10,install');

Route::middleware(['auth', 'may:modules.manage'])->prefix('hq')->whereUuid(['customer', 'release'])->group(function (): void {
    Route::get('/customers', [CustomersController::class, 'index']);
    Route::post('/customers', [CustomersController::class, 'store'])->middleware('throttle:30,10,customers');
    Route::get('/customers/{customer}', [CustomersController::class, 'show']);
    Route::put('/customers/{customer}', [CustomersController::class, 'update']);
    Route::post('/customers/{customer}/code', [CustomersController::class, 'code'])->middleware('throttle:10,10,customer-code');
    Route::post('/customers/{customer}/stop', [CustomersController::class, 'stop']);
    Route::get('/releases', [ReleasesController::class, 'index']);
    Route::post('/releases', [ReleasesController::class, 'store']);
    Route::post('/releases/{release}/step', [ReleasesController::class, 'step']);
    Route::post('/releases/{release}/stop', [ReleasesController::class, 'stop']);
    Route::post('/releases/keys', [ReleasesController::class, 'addKey']);
    Route::delete('/releases/keys/{id}', [ReleasesController::class, 'dropKey'])->where('id', '[a-z0-9-]+');
});
