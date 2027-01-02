<?php

use App\Http\Controllers\AreasController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\CareController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\IntegrationsController;
use App\Http\Controllers\LanguagesController;
use App\Http\Controllers\LookController;
use App\Http\Controllers\MeController;
use App\Http\Controllers\ModulesController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\PeopleController;
use App\Http\Controllers\RolesController;
use App\Http\Controllers\SecondStepController;
use App\Http\Controllers\SignInController;
use App\Http\Controllers\StartController;
use App\Http\Controllers\WelcomeController;
use App\Platform\FrontPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (Request $request, FrontPage $front) => $front->show($request))->name('home');
Route::post('/language', [LanguagesController::class, 'choose'])->middleware('throttle:60,1');
Route::get('/voice/{file}', [LanguagesController::class, 'voice'])->where('file', '[0-9a-f-]{36}\.(m4a|webm|ogg|mp3)');
Route::get('/brand/{file}', [BrandController::class, 'logo'])->where('file', '[0-9a-f-]{36}\.png');

Route::middleware('guest')->group(function (): void {
    Route::get('/sign-in', [SignInController::class, 'show'])->name('login');
    Route::post('/sign-in', [SignInController::class, 'store']);
    Route::post('/sign-in/phone', [SignInController::class, 'askCode']);
    Route::get('/sign-in/code', [SignInController::class, 'code']);
    Route::post('/sign-in/code', [SignInController::class, 'checkCode']);
    Route::get('/sign-in/who', [SignInController::class, 'who']);
    Route::post('/sign-in/who', [SignInController::class, 'chooseWho']);
    Route::get('/sign-in/second', [SignInController::class, 'second']);
    Route::post('/sign-in/second', [SignInController::class, 'checkSecond']);
    Route::get('/welcome/{token}', [WelcomeController::class, 'show'])->where('token', '[A-Za-z0-9]{48}');
    Route::post('/welcome/{token}', [WelcomeController::class, 'store'])->where('token', '[A-Za-z0-9]{48}');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/sign-out', [SignInController::class, 'destroy']);
    Route::get('/home', HomeController::class);
    Route::get('/me', [MeController::class, 'show']);
    Route::post('/me/sign-out-elsewhere', [MeController::class, 'signOutElsewhere']);
    Route::get('/second-step', [SecondStepController::class, 'show']);
    Route::post('/second-step', [SecondStepController::class, 'store'])->middleware('throttle:20,1');
});

Route::middleware('auth')->prefix('hq')->group(function (): void {
    Route::middleware('may:modules.manage')->group(function (): void {
        Route::get('/', OverviewController::class);
        Route::get('/start', [StartController::class, 'show']);
        Route::put('/start/checks/{check}', [StartController::class, 'sign']);
        Route::post('/start/{step}', [StartController::class, 'save']);
        Route::get('/modules', [ModulesController::class, 'index']);
        Route::put('/modules/{key}', [ModulesController::class, 'update']);
    });
    Route::middleware('may:integrations.manage')->group(function (): void {
        Route::get('/integrations', [IntegrationsController::class, 'index']);
        Route::put('/integrations/{key}', [IntegrationsController::class, 'update']);
        Route::post('/integrations/{key}/test', [IntegrationsController::class, 'test'])->middleware('throttle:10,1');
        Route::delete('/integrations/{key}', [IntegrationsController::class, 'destroy']);
    });
    Route::middleware('may:brand.manage')->group(function (): void {
        Route::get('/brand', [BrandController::class, 'show']);
        Route::post('/brand', [BrandController::class, 'update']);
    });
    Route::middleware('may:languages.manage')->group(function (): void {
        Route::get('/look', LookController::class);
        Route::get('/languages', [LanguagesController::class, 'index']);
        Route::get('/languages/{language}/{group}', [LanguagesController::class, 'show']);
        Route::put('/languages/{language}/{group}/open', [LanguagesController::class, 'open']);
        Route::put('/languages/{language}', [LanguagesController::class, 'write']);
        Route::post('/languages/{language}/voice', [LanguagesController::class, 'record']);
        Route::delete('/languages/{language}/voice', [LanguagesController::class, 'erase']);
    });
    Route::get('/health', [HealthController::class, 'show'])->middleware('may:health.see');
    Route::inertia('/bad-days', 'hq/BadDays')->middleware('may:health.see');
    Route::get('/care', [CareController::class, 'show'])->middleware('may:health.see');
    Route::post('/care', [CareController::class, 'want'])->middleware('may:modules.manage');

    Route::get('/people', [PeopleController::class, 'index'])->middleware('may:people.see');
    Route::middleware('may:people.manage')->group(function (): void {
        Route::get('/people/new', [PeopleController::class, 'create']);
        Route::post('/people', [PeopleController::class, 'store']);
        Route::put('/people/{person}', [PeopleController::class, 'update'])->whereUuid('person');
        Route::post('/people/{person}/roles', [PeopleController::class, 'give'])->whereUuid('person');
        Route::delete('/people/{person}/roles/{assignment}', [PeopleController::class, 'take'])->whereUuid(['person', 'assignment']);
    });
    Route::get('/people/{person}', [PeopleController::class, 'show'])->middleware('may:people.see')->whereUuid('person');
    Route::get('/areas/choose', [AreasController::class, 'choose']);
    Route::middleware('may:areas.manage')->group(function (): void {
        Route::get('/areas/{area?}', [AreasController::class, 'show'])->whereUuid('area');
        Route::post('/areas/{area}', [AreasController::class, 'store'])->whereUuid('area');
        Route::put('/areas/{area}', [AreasController::class, 'update'])->whereUuid('area');
    });
    Route::middleware('may:roles.manage')->group(function (): void {
        Route::get('/roles', [RolesController::class, 'index']);
        Route::put('/roles/{key}', [RolesController::class, 'update']);
    });
});
