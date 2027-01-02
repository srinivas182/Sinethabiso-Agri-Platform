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
            if ($this->app->make(ModuleManager::class)->isOn('platform-hq')) {
                $this->app->make(Customers::class)->watch($this->app->make(Mail::class), $this->app->make(Brand::class));
            }
        })->name('platform-watch')->everyTenMinutes()->onOneServer());
    }
}
