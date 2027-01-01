<?php

namespace Modules\Livestock;

use App\Platform\Field\FieldParts;
use App\Platform\Support\MonthParts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Farmers\FarmerMerged;

class LivestockServiceProvider extends ServiceProvider
{
    public function boot(FieldParts $parts): void
    {
        $phone = fn (): PhoneAnimals => $this->app->make(PhoneAnimals::class);
        foreach (['add', 'day', 'medicine', 'problem', 'end'] as $about) {
            $parts->work('livestock', "animals.{$about}", fn ($me, $data) => $phone()->do($about, $me, $data));
        }
        $parts->photo('livestock', 'animal', fn ($me, string $id) => $phone()->photo($me, $id));
        $parts->news('livestock', 'animals', fn ($me) => $phone()->news($me));
        $parts->facts('livestock', 'animals', fn (array $farmers) => $this->app->make(Animals::class)->of($farmers));
        $parts->card('livestock', 'animals', fn (string $farmer) => $this->app->make(Animals::class)->of([$farmer], 1)[$farmer] ?? []);
        Event::listen(FarmerMerged::class, fn (FarmerMerged $one) => $this->app->make(Animals::class)->move($one->double, $one->keep));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->job(new CountAnimals)->dailyAt('03:10')->onOneServer();
            $schedule->call(fn () => $this->app->make(MonthParts::class)->prepare('animal_diary'))->name('animal-diary-parts')->daily()->onOneServer();
        });
    }
}
