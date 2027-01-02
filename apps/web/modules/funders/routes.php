<?php

use Illuminate\Support\Facades\Route;
use Modules\Funders\ProgrammesController;

Route::middleware('auth')->whereUuid(['programme', 'link'])->group(function (): void {
    Route::middleware('may:results.see,goals.manage')->group(function (): void {
        Route::get('/results', [ProgrammesController::class, 'mine']);
        Route::get('/results/programme/{programme}', [ProgrammesController::class, 'results']);
    });
    Route::middleware('may:goals.manage')->prefix('hq/funders')->group(function (): void {
        Route::get('/', [ProgrammesController::class, 'index']);
        Route::post('/', [ProgrammesController::class, 'store']);
        Route::get('/{programme}', [ProgrammesController::class, 'show']);
        Route::put('/{programme}', [ProgrammesController::class, 'update']);
        Route::post('/{programme}/links', [ProgrammesController::class, 'link']);
        Route::post('/{programme}/links/{link}/stop', [ProgrammesController::class, 'stop']);
    });
});
Route::get('/results/{token}', [ProgrammesController::class, 'open'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1,results');
