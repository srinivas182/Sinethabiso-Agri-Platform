<?php

use Illuminate\Support\Facades\Route;
use Modules\Market\MarketController;
use Modules\Market\ShopController;
use Modules\Weighing\Weighing;

Route::middleware('auth')->whereUuid(['order', 'drive', 'buyer', 'claim', 'standing'])->where(['offer' => 'L'.Weighing::PATTERN])->group(function (): void {
    Route::get('/market/photo/{offer}', [ShopController::class, 'photo'])->middleware('may:market.buy,market.write,weights.write,weights.correct,payments.see');

    Route::middleware('may:market.buy')->prefix('shop')->group(function (): void {
        Route::get('/', [ShopController::class, 'index']);
        Route::get('/orders', [ShopController::class, 'orders']);
        Route::post('/orders', [ShopController::class, 'book'])->middleware('throttle:30,1');
        Route::get('/orders/{order}', [ShopController::class, 'order']);
        Route::post('/orders/{order}/cancel', [ShopController::class, 'cancel']);
        Route::post('/orders/{order}/claims', [ShopController::class, 'claim'])->middleware('throttle:20,10');
        Route::get('/weeks', [ShopController::class, 'weeks']);
        Route::post('/weeks', [ShopController::class, 'addWeek'])->middleware('throttle:60,10');
        Route::delete('/weeks/{standing}', [ShopController::class, 'dropWeek']);
    });

    Route::prefix('hq/market')->group(function (): void {
        Route::get('/numbers', [MarketController::class, 'numbers'])->middleware('may:reports.see,market.write,payments.see');
        Route::post('/loads/{offer}/photo', [MarketController::class, 'setPhoto'])->middleware('may:market.write,weights.write,weights.correct');
        Route::middleware('may:market.write,payments.see')->group(function (): void {
            Route::get('/', [MarketController::class, 'index']);
            Route::get('/loads/{offer}', [MarketController::class, 'load']);
            Route::get('/orders', [MarketController::class, 'orderList']);
            Route::get('/orders/{order}', [MarketController::class, 'order']);
            Route::get('/prices', [MarketController::class, 'priceList']);
            Route::get('/claims/{claim}/photo', [MarketController::class, 'claimPhoto']);
        });
        Route::middleware('may:market.write,deliveries.write')->group(function (): void {
            Route::get('/drives/{drive}', [MarketController::class, 'drive']);
            Route::post('/drives/{drive}/load', [MarketController::class, 'fetch']);
            Route::post('/orders/{order}/hand', [MarketController::class, 'hand']);
            Route::post('/orders/{order}/closed', [MarketController::class, 'closed']);
        });
        Route::middleware('may:market.write')->group(function (): void {
            Route::post('/loads/{offer}/cheaper', [MarketController::class, 'cheaper']);
            Route::post('/loads/{offer}/close', [MarketController::class, 'close']);
            Route::post('/loads/{offer}/stop', [MarketController::class, 'stop']);
            Route::post('/orders/{order}/cancel', [MarketController::class, 'cancel']);
            Route::post('/drives', [MarketController::class, 'plan']);
            Route::post('/drives/{drive}/cancel', [MarketController::class, 'dropDrive']);
            Route::post('/prices', [MarketController::class, 'setPrice']);
            Route::get('/buyers', [MarketController::class, 'buyers']);
            Route::post('/buyers', [MarketController::class, 'addBuyer'])->middleware('throttle:60,10');
            Route::post('/buyers/{buyer}/limit', [MarketController::class, 'limit']);
            Route::post('/buyers/{buyer}/stop', [MarketController::class, 'stopBuyer']);
        });
    });
});
