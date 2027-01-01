<?php

namespace Modules\Landing;

use App\Platform\FrontPage;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;

class LandingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->make(FrontPage::class)->offer('landing', fn (Request $request) => $this->app->make(LandingController::class)->show($request));
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => DemoRequest::eraseOld())->name('demo-requests-old')->daily()->onOneServer();
        });
    }
}
