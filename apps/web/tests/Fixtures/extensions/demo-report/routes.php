<?php

use Extensions\DemoReport\ReportController;
use Illuminate\Support\Facades\Route;

Route::get('/demo-report', ReportController::class);
