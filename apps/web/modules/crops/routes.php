<?php

use Illuminate\Support\Facades\Route;
use Modules\Crops\CatalogueController;
use Modules\Crops\FarmController;
use Modules\Crops\HarvestController;
use Modules\Crops\MineController;

Route::middleware('auth')->whereUuid(['farmer', 'planting', 'plot', 'problem', 'crop', 'spray'])->group(function (): void {
    Route::get('/my/farm', [MineController::class, 'show']);
    Route::post('/my/farm/{planting}/harvest', [MineController::class, 'harvest'])->middleware('throttle:30,1');
    Route::post('/my/farm/{planting}/problem', [MineController::class, 'problem'])->middleware('throttle:20,1');
    Route::get('/hq/crops/problems/{problem}/photo', [FarmController::class, 'photo']);

    Route::middleware('may:farmers.see')->group(function (): void {
        Route::get('/hq/crops', HarvestController::class);
        Route::get('/hq/crops/problems', [FarmController::class, 'problems']);
        Route::get('/hq/farmers/{farmer}/farm', [FarmController::class, 'show']);
    });
    Route::middleware('may:farmers.write')->group(function (): void {
        Route::post('/hq/farmers/{farmer}/plots', [FarmController::class, 'plot']);
        Route::delete('/hq/farmers/{farmer}/plots/{plot}', [FarmController::class, 'closePlot']);
        Route::post('/hq/farmers/{farmer}/plantings', [FarmController::class, 'plant']);
        Route::put('/hq/plantings/{planting}', [FarmController::class, 'change']);
        Route::post('/hq/plantings/{planting}/care', [FarmController::class, 'care']);
        Route::post('/hq/plantings/{planting}/harvest', [FarmController::class, 'harvest']);
        Route::post('/hq/plantings/{planting}/problem', [FarmController::class, 'problem']);
        Route::post('/hq/plantings/{planting}/end', [FarmController::class, 'end']);
        Route::post('/hq/crops/problems/{problem}/answer', [FarmController::class, 'answer']);
    });
    Route::middleware('may:crops.manage')->prefix('hq/crops')->group(function (): void {
        Route::get('/list', [CatalogueController::class, 'index']);
        Route::post('/start', [CatalogueController::class, 'start']);
        Route::post('/list', [CatalogueController::class, 'store']);
        Route::put('/list/{crop}', [CatalogueController::class, 'update']);
        Route::put('/list/{crop}/open', [CatalogueController::class, 'open']);
        Route::post('/sprays', [CatalogueController::class, 'spray']);
        Route::delete('/sprays/{spray}', [CatalogueController::class, 'closeSpray']);
    });
});
