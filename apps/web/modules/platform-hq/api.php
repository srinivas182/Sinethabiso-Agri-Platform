<?php

use Illuminate\Support\Facades\Route;
use Modules\PlatformHq\CareController;
use Modules\PlatformHq\KnowCustomer;

// For the caretaker on the server of a customer.
Route::prefix('care')->group(function (): void {
    Route::post('/begin', [CareController::class, 'begin'])->middleware('throttle:20,10,care-begin');
    Route::middleware(KnowCustomer::class)->group(function (): void {
        Route::post('/hello', [CareController::class, 'hello']);
        Route::get('/releases/{number}/{name}', [CareController::class, 'file'])->whereNumber('number')->where('name', '[a-z0-9./-]+');
    });
});
