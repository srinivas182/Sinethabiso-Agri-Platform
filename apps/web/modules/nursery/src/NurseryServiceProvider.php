<?php

namespace Modules\Nursery;

use App\Platform\Field\AlertParts;
use App\Platform\Field\FieldParts;
use App\Platform\Support\MonthParts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

class NurseryServiceProvider extends ServiceProvider
{
    public function boot(FieldParts $parts, AlertParts $alerts): void
    {
        $phone = fn (): PhoneNursery => $this->app->make(PhoneNursery::class);
        foreach (['sow', 'water', 'feed', 'spray', 'count', 'move', 'step', 'lose', 'check'] as $about) {
            $parts->work('nursery', "nursery.{$about}", fn ($me, $data, $at) => $phone()->do($about, $me, $data));
        }
        $parts->worker('nursery', 'nursery.write');
        $parts->worker('nursery', 'nursery.release');
        $parts->photo('nursery', 'plants', fn ($me, string $id) => $phone()->photo($me, $id));
        $parts->news('nursery', 'nursery', fn ($me) => $phone()->news($me));
        $alerts->find('nursery', fn (): iterable => $this->app->make(Warnings::class)->find());

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => $this->app->make(MonthParts::class)->prepare('nursery_diary'))->name('nursery-diary-parts')->daily()->onOneServer();
        });
    }
}
