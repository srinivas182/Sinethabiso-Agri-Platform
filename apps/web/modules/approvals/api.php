<?php

use Illuminate\Support\Facades\Route;
use Modules\Approvals\PhotoController;
use Modules\FieldApp\KnowDevice;

Route::middleware([KnowDevice::class, 'throttle:phones'])->get('/yes/{kind}/{id}/photo', PhotoController::class)->where(['kind' => '[a-z]{2,20}'])->whereUuid('id');
