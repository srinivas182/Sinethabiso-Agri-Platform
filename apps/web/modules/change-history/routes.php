<?php

use App\Http\Middleware\EnsureOwner;
use Illuminate\Support\Facades\Route;
use Modules\ChangeHistory\ChangeHistoryController;

Route::middleware(['auth', EnsureOwner::class])->get('/hq/history', ChangeHistoryController::class)->name('history');
