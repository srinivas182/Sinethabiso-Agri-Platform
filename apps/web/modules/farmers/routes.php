<?php

use Illuminate\Support\Facades\Route;
use Modules\Farmers\DocumentsController;
use Modules\Farmers\FarmersController;
use Modules\Farmers\ImportsController;
use Modules\Farmers\MineController;

Route::middleware('auth')->group(function (): void {
    Route::get('/my/answers', [MineController::class, 'show']);
    Route::post('/my/answers', [MineController::class, 'answer'])->middleware('throttle:30,1');
});

Route::middleware('auth')->prefix('hq/farmers')->group(function (): void {
    Route::middleware('may:farmers.write')->group(function (): void {
        Route::get('/new', [FarmersController::class, 'create']);
        Route::post('/doubles', [FarmersController::class, 'doubles'])->middleware('throttle:120,1');
        Route::post('/', [FarmersController::class, 'store']);
        Route::get('/list', [ImportsController::class, 'create']);
        Route::post('/list', [ImportsController::class, 'store'])->middleware('throttle:20,1');
        Route::get('/list/{import}', [ImportsController::class, 'show'])->whereUuid('import');
        Route::post('/list/{import}', [ImportsController::class, 'start'])->whereUuid('import');

        Route::whereUuid(['farmer', 'document'])->group(function (): void {
            Route::put('/{farmer}', [FarmersController::class, 'update']);
            Route::post('/{farmer}/answers', [FarmersController::class, 'answer']);
            Route::post('/{farmer}/photo', [FarmersController::class, 'keepPhoto']);
            Route::post('/{farmer}/place', [FarmersController::class, 'keepPlace']);
            Route::post('/{farmer}/left', [FarmersController::class, 'leave']);
            Route::post('/{farmer}/merge', [FarmersController::class, 'merge']);
            Route::post('/{farmer}/papers', [DocumentsController::class, 'store']);
            Route::get('/{farmer}/papers/{document}', [DocumentsController::class, 'show']);
            Route::delete('/{farmer}/papers/{document}', [DocumentsController::class, 'destroy']);
        });
    });
    Route::middleware('may:farmers.see')->group(function (): void {
        Route::get('/', [FarmersController::class, 'index']);
        Route::get('/{farmer}', [FarmersController::class, 'show'])->whereUuid('farmer');
        Route::get('/{farmer}/photo', [FarmersController::class, 'photoOf'])->whereUuid('farmer');
        Route::get('/{farmer}/card', [FarmersController::class, 'card'])->whereUuid('farmer');
    });
});
