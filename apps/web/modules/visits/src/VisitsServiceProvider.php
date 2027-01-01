<?php

namespace Modules\Visits;

use App\Platform\Field\FieldParts;
use App\Platform\Field\WardParts;
use App\Platform\Support\MonthParts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Farmers\FarmerMerged;

class VisitsServiceProvider extends ServiceProvider
{
    public function boot(FieldParts $parts, WardParts $wards): void
    {
        $rounds = fn (): Rounds => $this->app->make(Rounds::class);
        $parts->work('visits', 'visit.add', fn ($me, $data, $at) => $rounds()->fromPhone('visit', $me, $data, $at));
        $parts->work('visits', 'job.done', fn ($me, $data, $at) => $rounds()->fromPhone('job', $me, $data, $at));
        $parts->news('visits', 'round', fn ($me) => $rounds()->news($me));
        $parts->facts('visits', 'visit', fn (array $farmers) => $rounds()->facts($farmers));
        $parts->card('visits', 'visits', fn (string $farmer) => Visit::where('farmer_id', $farmer)->where('visited_on', '>', today()->subYears(2))->orderByDesc('visited_on')->orderByDesc('visited_at')->limit(3)->get()->map(fn (Visit $one) => $one->toPage())->all());
        $wards->number('visits', fn ($ward) => $rounds()->numbers($ward));
        $wards->waits('visits', fn ($me, $ward) => $rounds()->waiting($me, $ward));
        Event::listen(FarmerMerged::class, fn (FarmerMerged $one) => $rounds()->move($one->double, $one->keep));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => $this->app->make(MonthParts::class)->prepare('visits'))->name('visits-parts')->daily()->onOneServer();
        });
    }
}
