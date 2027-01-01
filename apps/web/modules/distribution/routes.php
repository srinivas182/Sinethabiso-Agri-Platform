<?php

use Illuminate\Support\Facades\Route;
use Modules\Distribution\GivingController;
use Modules\Distribution\WishController;

Route::middleware('auth')->whereUuid(['farmer', 'wish', 'allotment', 'nursery', 'trip', 'stop', 'batch'])->whereIn('about', ['planted', 'died'])->group(function (): void {
    Route::get('/my/seedlings', [WishController::class, 'mine']);
    Route::post('/my/seedlings', [WishController::class, 'wishMine'])->middleware('throttle:30,1');
    Route::post('/my/seedlings/{allotment}/{about}', [WishController::class, 'workMine']);

    Route::get('/hq/farmers/{farmer}/plants', [WishController::class, 'farm'])->middleware('may:farmers.see');
    Route::post('/hq/farmers/{farmer}/plants', [WishController::class, 'store'])->middleware('may:farmers.write');

    Route::prefix('hq/giving')->group(function (): void {
        Route::get('/wishes', [WishController::class, 'ward'])->middleware('may:farmers.see');
        Route::post('/wishes', [WishController::class, 'agree'])->middleware('may:jobs.give');
        Route::middleware('may:farmers.write')->group(function (): void {
            Route::delete('/wishes/{wish}', [WishController::class, 'destroy']);
            Route::post('/plants/{allotment}/{about}', [WishController::class, 'work']);
        });
        Route::get('/numbers', [GivingController::class, 'numbers'])->middleware('may:reports.see,nursery.plan');
        Route::get('/batch/{batch}', [GivingController::class, 'batch'])->middleware('may:nursery.plan,nursery.release,reports.see');
        Route::get('/trips/{trip}', [GivingController::class, 'trip'])->middleware('may:nursery.plan,deliveries.write');
        Route::middleware('may:nursery.plan')->group(function (): void {
            Route::get('/', [GivingController::class, 'index']);
            Route::get('/trips', [GivingController::class, 'trips']);
            Route::post('/{nursery}/share', [GivingController::class, 'share']);
            Route::post('/{nursery}/undo', [GivingController::class, 'undo']);
            Route::post('/{nursery}/send', [GivingController::class, 'send']);
            Route::post('/{nursery}/goods', [GivingController::class, 'addGoods']);
            Route::post('/{nursery}/trips', [GivingController::class, 'planTrip']);
            Route::post('/trips/{trip}/cancel', [GivingController::class, 'cancel']);
            Route::post('/give/{allotment}', [GivingController::class, 'give']);
            Route::post('/stops/{stop}', [GivingController::class, 'stop']);
        });
    });
});
