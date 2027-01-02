<?php

use Illuminate\Support\Facades\Route;
use Modules\Market\AccountController;
use Modules\Market\ContractsController;
use Modules\Market\DoorController;
use Modules\Market\MarketController;
use Modules\Market\ShopController;
use Modules\Weighing\Weighing;

// For everybody. Photos of food are no secret, and nobody sees whose food it is.
Route::get('/market', [DoorController::class, 'show'])->middleware('throttle:120,1');
Route::get('/market/photo/{offer}', [ShopController::class, 'photo'])->where(['offer' => 'L'.Weighing::PATTERN])->middleware('throttle:600,1');
Route::middleware('guest')->prefix('market/join')->group(function (): void {
    Route::get('/', [DoorController::class, 'form']);
    Route::post('/', [DoorController::class, 'ask'])->middleware('throttle:20,10');
    Route::get('/code', [DoorController::class, 'code']);
    Route::post('/code', [DoorController::class, 'check'])->middleware('throttle:20,10');
});

Route::middleware('auth')->whereUuid(['order', 'drive', 'buyer', 'claim', 'standing', 'person', 'place', 'contract', 'payment'])->where(['offer' => 'L'.Weighing::PATTERN])->group(function (): void {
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
        Route::get('/account', [AccountController::class, 'show']);
        Route::post('/people', [AccountController::class, 'addPerson'])->middleware('throttle:20,10');
        Route::delete('/people/{person}', [AccountController::class, 'dropPerson']);
        Route::post('/places', [AccountController::class, 'addPlace'])->middleware('throttle:60,10');
        Route::delete('/places/{place}', [AccountController::class, 'closePlace']);
        Route::get('/contracts', [AccountController::class, 'contracts']);
        Route::post('/contracts', [AccountController::class, 'want'])->middleware('throttle:20,10');
        Route::post('/contracts/{contract}/answer', [AccountController::class, 'answer']);
        Route::get('/list.csv', [AccountController::class, 'list'])->middleware('throttle:20,1');
        Route::get('/food-safety.csv', [AccountController::class, 'safety'])->middleware('throttle:10,1');
        Route::post('/orders/{order}/pay', [AccountController::class, 'pay'])->middleware('throttle:20,1');
        Route::get('/pay/{payment}', [AccountController::class, 'example']);
        Route::post('/pay/{payment}', [AccountController::class, 'examplePays']);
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
            Route::get('/contracts', [ContractsController::class, 'index']);
            Route::get('/contracts/{contract}', [ContractsController::class, 'show']);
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
            Route::post('/elsewhere', [MarketController::class, 'elsewhere']);
            Route::post('/loads/{offer}/gift', [MarketController::class, 'gift']);
            Route::post('/buyers/{buyer}/charity', [MarketController::class, 'charity']);
            Route::post('/contracts', [ContractsController::class, 'store']);
            Route::post('/contracts/{contract}/price', [ContractsController::class, 'price']);
            Route::post('/contracts/{contract}/end', [ContractsController::class, 'end']);
            Route::get('/buyers', [MarketController::class, 'buyers']);
            Route::post('/buyers', [MarketController::class, 'addBuyer'])->middleware('throttle:60,10');
            Route::post('/buyers/{buyer}/limit', [MarketController::class, 'limit']);
            Route::post('/buyers/{buyer}/stop', [MarketController::class, 'stopBuyer']);
        });
    });
});
