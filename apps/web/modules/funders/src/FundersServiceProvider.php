<?php

namespace Modules\Funders;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

class FundersServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(function (): void {
            // A programme that ended is counted for the last time some days after its end.
            foreach (Programme::query()->whereNull('closed_at')->where('to_on', '>=', today()->subDays(10))->pluck('id') as $id) {
                CountProgramme::dispatch($id);
            }
        })->name('funders-count')->dailyAt('04:10')->onOneServer());
    }
}
