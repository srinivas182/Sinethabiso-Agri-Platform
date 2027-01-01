<?php

use Illuminate\Support\Facades\Route;
use Modules\FieldApp\DevicesController;

Route::middleware('auth')->post('/people/{person}/phones/{device}/erase', [DevicesController::class, 'erase'])->whereUuid(['person', 'device']);
