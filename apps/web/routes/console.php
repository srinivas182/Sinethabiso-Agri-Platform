<?php

use App\Platform\Health\Health;
use App\Platform\Health\WorkerBeat;
use App\Platform\History\HistoryPartitions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function (): void {
    Cache::put(Health::SCHEDULER_BEAT, now()->toIso8601String(), 3600);
    WorkerBeat::dispatch();
})->name('beat')->everyMinute()->onOneServer();

Schedule::call(fn () => app(HistoryPartitions::class)->prepare())->name('history-partitions')->daily()->onOneServer();
