<?php

use Illuminate\Support\Facades\Route;
use Modules\Livestock\AnimalsController;
use Modules\Livestock\CatalogueController;
use Modules\Livestock\MineController;
use Modules\Livestock\OutlookController;

Route::middleware('auth')->whereUuid(['farmer', 'group', 'problem', 'kind', 'medicine', 'alarm'])->group(function (): void {
    Route::get('/my/animals', [MineController::class, 'show']);
    Route::post('/my/animals/{group}/day', [MineController::class, 'day'])->middleware('throttle:60,1');
    Route::post('/my/animals/{group}/problem', [MineController::class, 'problem'])->middleware('throttle:20,1');
    Route::get('/hq/animals/problems/{problem}/photo', [AnimalsController::class, 'photo']);

    Route::middleware('may:farmers.see')->group(function (): void {
        Route::get('/hq/animals', OutlookController::class);
        Route::get('/hq/animals/problems', [AnimalsController::class, 'problems']);
        Route::get('/hq/farmers/{farmer}/animals', [AnimalsController::class, 'show']);
    });
    Route::middleware('may:farmers.write')->group(function (): void {
        Route::post('/hq/farmers/{farmer}/animals', [AnimalsController::class, 'add']);
        Route::put('/hq/animals/{group}', [AnimalsController::class, 'change']);
        Route::post('/hq/animals/{group}/day', [AnimalsController::class, 'day']);
        Route::post('/hq/animals/{group}/medicine', [AnimalsController::class, 'medicine']);
        Route::post('/hq/animals/{group}/problem', [AnimalsController::class, 'problem']);
        Route::post('/hq/animals/{group}/end', [AnimalsController::class, 'end']);
        Route::post('/hq/animals/problems/{problem}/answer', [AnimalsController::class, 'answer']);
        Route::post('/hq/animals/alarms/{alarm}/close', [AnimalsController::class, 'closeAlarm']);
    });
    Route::middleware('may:animals.manage')->prefix('hq/animals')->group(function (): void {
        Route::get('/list', [CatalogueController::class, 'index']);
        Route::post('/start', [CatalogueController::class, 'start']);
        Route::post('/list', [CatalogueController::class, 'store']);
        Route::put('/list/{kind}', [CatalogueController::class, 'update']);
        Route::put('/list/{kind}/open', [CatalogueController::class, 'open']);
        Route::post('/medicines', [CatalogueController::class, 'medicine']);
        Route::delete('/medicines/{medicine}', [CatalogueController::class, 'closeMedicine']);
    });
});
