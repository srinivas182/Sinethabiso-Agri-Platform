<?php

use Illuminate\Support\Facades\Route;
use Modules\ChangeHistory\ChangeHistoryController;

Route::middleware(['auth', 'may:history.see'])->get('/hq/history', ChangeHistoryController::class)->name('history');
