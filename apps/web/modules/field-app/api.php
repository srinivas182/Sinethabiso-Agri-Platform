<?php

use Illuminate\Support\Facades\Route;
use Modules\FieldApp\KnowDevice;
use Modules\FieldApp\SignInController;
use Modules\FieldApp\SyncController;

Route::middleware('throttle:phones')->group(function (): void {
    Route::post('/sign-in/phone', [SignInController::class, 'askCode']);
    Route::post('/sign-in/code', [SignInController::class, 'checkCode']);
    Route::post('/sign-in/who', [SignInController::class, 'who']);
    Route::post('/sign-in/second', [SignInController::class, 'secondStep']);
});

Route::middleware([KnowDevice::class, 'throttle:phones'])->group(function (): void {
    Route::get('/sync', [SyncController::class, 'fetch']);
    Route::post('/sync', [SyncController::class, 'send']);
    Route::post('/photos', [SyncController::class, 'photo']);
    Route::post('/sign-out', [SignInController::class, 'destroy']);
});
