<?php

namespace Modules\PlatformHq;

use App\Platform\Brand\Brand;
use App\Platform\Mail\Mail;
use App\Platform\Modules\ModuleManager;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

class PlatformHqServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->commands([HqCommand::class]);
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(function (): void {
            if (app(ModuleManager::class)->isOn('platform-hq')) {
                app(Customers::class)->watch(app(Mail::class), app(Brand::class));
            }
        })->name('platform-watch')->everyTenMinutes()->onOneServer());
    }
}
