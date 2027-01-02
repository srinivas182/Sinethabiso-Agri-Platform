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
        app(FrontPage::class)->offer('landing', fn (Request $request) => app(LandingController::class)->show($request));
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => DemoRequest::eraseOld())->name('demo-requests-old')->daily()->onOneServer();
        });
    }
}
