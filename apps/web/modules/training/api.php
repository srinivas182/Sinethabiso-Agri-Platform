<?php

use Illuminate\Support\Facades\Route;
use Modules\Training\LessonsController;

Route::get('/lesson-files/{file}', [LessonsController::class, 'file'])->whereUuid('file');
