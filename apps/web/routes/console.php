<?php

use App\Platform\Brand\Brand;
use App\Platform\Health\Health;
use App\Platform\Health\Watch;
use App\Platform\Health\WorkerBeat;
use App\Platform\History\HistoryPartitions;
use App\Platform\History\SealHistory;
use App\Platform\History\SendSum;
use App\Platform\Mail\Mail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function (): void {
    Cache::put(Health::SCHEDULER_BEAT, now()->toIso8601String(), 3600);
    WorkerBeat::dispatch();
})->name('beat')->everyMinute()->onOneServer();

Schedule::call(fn () => app(Watch::class)->look(app(Health::class), app(Mail::class), app(Brand::class)))->name('watch')->everyTenMinutes()->onOneServer();

Schedule::call(fn () => app(HistoryPartitions::class)->prepare())->name('history-partitions')->daily()->onOneServer();

Schedule::job(new SealHistory)->name('history-seals')->everyTenMinutes()->onOneServer();
// A number that lies in the mailbox of somebody else is a proof that nobody here can change.
Schedule::job(new SendSum)->name('history-sum')->weeklyOn(1, '07:10')->timezone((string) config('tshala.zone'))->onOneServer();
