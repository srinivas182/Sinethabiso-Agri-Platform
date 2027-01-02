<?php

use Illuminate\Support\Facades\Route;
use Modules\Support\DeskController;
use Modules\Support\GuideController;
use Modules\Support\HelpController;

Route::get('/help', [HelpController::class, 'index'])->middleware('throttle:60,1,help');
// Anybody can press it, so one address can press it only some times.
Route::post('/help', [HelpController::class, 'call'])->middleware('throttle:5,60,help-call');

// For everybody who works here. Nothing on it is a secret.
Route::get('/guides', [GuideController::class, 'show'])->middleware('auth');

Route::middleware(['auth', 'may:support.help'])->prefix('hq/support')->whereUuid(['call', 'person', 'look', 'device'])->group(function (): void {
    Route::get('/', [DeskController::class, 'index']);
    Route::post('/find', [DeskController::class, 'find'])->middleware('throttle:30,1,support-find');
    Route::post('/calls/{call}/take', [DeskController::class, 'take']);
    Route::post('/calls/{call}/back', [DeskController::class, 'giveBack']);
    Route::post('/calls/{call}/done', [DeskController::class, 'finish']);
    Route::post('/people/{person}', [DeskController::class, 'look']);
    Route::get('/looks/{look}', [DeskController::class, 'show']);
    Route::post('/looks/{look}/sign-out', [DeskController::class, 'signOut']);
    Route::post('/looks/{look}/correct', [DeskController::class, 'correct']);
    Route::post('/looks/{look}/phones/{device}', [DeskController::class, 'closePhone']);
});
