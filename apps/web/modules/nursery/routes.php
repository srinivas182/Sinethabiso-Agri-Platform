<?php

use Illuminate\Support\Facades\Route;
use Modules\Nursery\NurseryController;
use Modules\Nursery\PlanController;

// The label on a tray. Everybody may look what it is. Nobody sees a name.
Route::get('/plants/{code}', [NurseryController::class, 'check'])->where('code', '[Bb]-[0-9A-Za-z]{4}-[0-9A-Za-z]{4}')->middleware('throttle:60,1');

Route::middleware('auth')->prefix('hq/nursery')->whereUuid(['batch', 'nursery', 'place', 'lot', 'way', 'check'])->group(function (): void {
    Route::middleware('may:'.implode(',', NurseryController::RIGHTS))->group(function (): void {
        Route::get('/', [NurseryController::class, 'index']);
        Route::get('/batches', [NurseryController::class, 'batches']);
        Route::get('/batches/{batch}', [NurseryController::class, 'show']);
        Route::get('/batches/{batch}/label', [NurseryController::class, 'label']);
        Route::get('/checks/{check}/photo', [NurseryController::class, 'photo']);
        Route::get('/plan', [PlanController::class, 'plan']);
        Route::get('/seed', [PlanController::class, 'seed']);
        Route::get('/stock', [PlanController::class, 'stock']);
    });
    Route::middleware('may:nursery.write')->post('/do/{about}', [NurseryController::class, 'work'])->whereIn('about', ['sow', 'water', 'feed', 'spray', 'count', 'move', 'step', 'lose']);
    Route::middleware('may:nursery.release')->group(function (): void {
        Route::get('/check', [NurseryController::class, 'checks']);
        Route::post('/check', [NurseryController::class, 'work'])->defaults('about', 'check');
    });
    Route::middleware('may:nursery.plan,nursery.release')->post('/seed/{lot}/close', [PlanController::class, 'closeSeed']);
    Route::middleware('may:nursery.plan')->group(function (): void {
        Route::post('/', [NurseryController::class, 'addNursery']);
        Route::post('/{nursery}/places', [NurseryController::class, 'addPlace']);
        Route::delete('/places/{place}', [NurseryController::class, 'closePlace']);
        Route::post('/batches/{batch}/end', [NurseryController::class, 'end']);
        Route::post('/needs', [PlanController::class, 'need']);
        Route::post('/{nursery}/batches', [PlanController::class, 'store']);
        Route::post('/{nursery}/seed', [PlanController::class, 'addSeed']);
    });
    Route::middleware('may:nursery.plan,crops.manage')->group(function (): void {
        Route::post('/ways/start', [PlanController::class, 'start']);
        Route::put('/ways/{way}', [PlanController::class, 'way']);
        Route::put('/ways/{way}/open', [PlanController::class, 'open']);
    });
});
