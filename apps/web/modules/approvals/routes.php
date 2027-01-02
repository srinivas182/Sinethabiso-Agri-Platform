<?php

use Illuminate\Support\Facades\Route;
use Modules\Approvals\AuditController;
use Modules\Approvals\YesController;

Route::middleware('auth')->prefix('hq')->whereUuid(['stand', 'audit', 'item', 'point', 'said', 'odd'])->group(function (): void {
    Route::middleware('may:reports.see,jobs.give,messages.write,weights.correct,costs.agree,payments.approve,payments.see,people.manage,roles.manage,costs.write,nursery.write,weights.write,weights.grade,farmers.see')->prefix('yes')->group(function (): void {
        Route::get('/', [YesController::class, 'index']);
        Route::get('/away', [YesController::class, 'away']);
        Route::post('/away', [YesController::class, 'setAway'])->middleware('throttle:20,10');
        Route::post('/away/{stand}/end', [YesController::class, 'endAway']);
        Route::get('/rules', [YesController::class, 'rules']);
        Route::post('/rules', [YesController::class, 'setRules'])->middleware('throttle:20,10');
        // Each module decides by its own rules, so this page opens nothing that the module keeps closed.
        Route::post('/{kind}/{id}', [YesController::class, 'decide'])->where(['kind' => '[a-z-]{2,20}', 'id' => '[A-Za-z0-9:-]{1,60}'])->middleware('throttle:60,1');
    });
    Route::prefix('audit')->group(function (): void {
        // The person who was asked comes in without any right of an auditor.
        Route::get('/points/{point}', [AuditController::class, 'point']);
        Route::get('/points/{point}/files/{said}', [AuditController::class, 'file']);
        Route::post('/points/{point}/answer', [AuditController::class, 'answer'])->middleware('throttle:20,10');
        Route::middleware('may:audit.write,audit.see')->group(function (): void {
            Route::get('/', [AuditController::class, 'index']);
            Route::get('/{audit}', [AuditController::class, 'show']);
        });
        Route::middleware('may:audit.write')->group(function (): void {
            Route::post('/', [AuditController::class, 'store']);
            Route::get('/odd', [AuditController::class, 'odd']);
            Route::post('/odd/{odd}', [AuditController::class, 'fine']);
            Route::get('/people', [AuditController::class, 'people'])->middleware('throttle:120,1');
            Route::get('/trail/{kind}/{about}', [AuditController::class, 'trail'])->where(['kind' => '[a-z]{2,20}', 'about' => '[A-Za-z0-9-]{6,40}']);
            Route::post('/points', [AuditController::class, 'ask'])->middleware('throttle:60,10');
            Route::post('/points/{point}/judge', [AuditController::class, 'judge']);
            Route::post('/items/{item}', [AuditController::class, 'mark']);
            Route::post('/{audit}/samples', [AuditController::class, 'sample'])->middleware('throttle:30,10');
            Route::post('/{audit}/close', [AuditController::class, 'close']);
        });
    });
});
