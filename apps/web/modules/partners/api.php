<?php

use Illuminate\Support\Facades\Route;
use Modules\Partners\ApiController;
use Modules\Partners\KnowPartner;

// Without session and cookies. The key is the only thing that counts.
Route::prefix('partner')->group(function (): void {
    Route::get('/me', [ApiController::class, 'me'])->middleware(KnowPartner::class);
    Route::get('/stock', [ApiController::class, 'stock'])->middleware(KnowPartner::class.':stock');
    Route::get('/coming', [ApiController::class, 'coming'])->middleware(KnowPartner::class.':stock');
    Route::get('/orders', [ApiController::class, 'orders'])->middleware(KnowPartner::class.':orders');
    Route::post('/orders', [ApiController::class, 'book'])->middleware(KnowPartner::class.':book');
    Route::get('/orders/{number}', [ApiController::class, 'order'])->middleware(KnowPartner::class.':orders');
    Route::post('/orders/{number}/cancel', [ApiController::class, 'cancel'])->middleware(KnowPartner::class.':book');
    Route::get('/loads/{number}', [ApiController::class, 'load'])->middleware(KnowPartner::class.':trace');
});
