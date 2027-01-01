<?php

namespace Modules\Training;

use App\Platform\Field\FieldParts;
use App\Platform\Modules\ModuleManager;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Farmers\Farmer;
use Modules\Farmers\FarmerMerged;

class TrainingServiceProvider extends ServiceProvider
{
    public function boot(FieldParts $parts): void
    {
        $work = fn (): PhoneWork => $this->app->make(PhoneWork::class);
        $parts->work('training', 'training.add', fn ($me, $data, $at) => $work()->plan($me, $data, $at));
        $parts->work('training', 'training.came', fn ($me, $data, $at) => $work()->came($me, $data, $at));
        $parts->work('training', 'training.done', fn ($me, $data, $at) => $work()->finish($me, $data, $at));
        $parts->work('training', 'lesson.done', fn ($me, $data, $at) => $work()->learn($me, $data, $at));
        $parts->news('training', 'lessons', fn ($me) => $work()->lessons($me));
        $parts->news('training', 'advice', fn ($me) => $work()->advice($me));
        $parts->news('training', 'days', fn ($me) => $work()->days($me));
        $parts->facts('training', 'learned', fn (array $farmers) => $work()->facts($farmers));
        $parts->card('training', 'lessons', fn (string $farmer) => $work()->card($farmer));

        // A farmer is new, farms something else, left or learned: then the ward is counted again, a moment later.
        Farmer::saved(function (Farmer $farmer): void {
            if ($this->app->make(ModuleManager::class)->isOn('training')) {
                CountNeeds::dispatch($farmer->area_id)->delay(20)->afterCommit();
            }
        });
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->job(new CountNeeds)->dailyAt('02:10')->onOneServer());

        Event::listen(FarmerMerged::class, fn (FarmerMerged $one) => $this->app->make(Training::class)->move($one->double, $one->keep));
    }
}
