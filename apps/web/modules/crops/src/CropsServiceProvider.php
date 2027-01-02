<?php

namespace Modules\Crops;

use App\Models\User;
use App\Platform\Field\AlertParts;
use App\Platform\Field\FieldParts;
use App\Platform\Field\LotFacts;
use App\Platform\Field\OwnFacts;
use App\Platform\Field\Produce;
use App\Platform\Field\WardParts;
use App\Platform\People\Area;
use App\Platform\Privacy\PersonData;
use App\Platform\Start\StartParts;
use App\Platform\Support\MonthParts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Farmers\Farmer;
use Modules\Farmers\FarmerMerged;
use Modules\Farmers\Purpose;

class CropsServiceProvider extends ServiceProvider
{
    public function boot(FieldParts $parts, WardParts $wards, AlertParts $alerts, LotFacts $lots, OwnFacts $own): void
    {
        $this->app->make(StartParts::class)->need('crops', 'crops', 'Growing times', 'Somebody who knows farming opens each crop', '/hq/crops', 'an expert', fn (): bool => Crop::query()->open()->exists());
        MyData::add($this->app->make(PersonData::class));
        $own->tell('crops', 'farm', '/my/farm', fn (string $farmer, string $language): array => $this->app->make(Farm::class)->told($farmer, $language));
        $lots->tell('crops', fn (array $load): array => $this->app->make(LotSprays::class)->of($load));
        $alerts->find('crops', function (): iterable {
            // Two days is what we promise.
            foreach (DB::table('crop_problems')->join('areas', 'areas.path', '=', 'crop_problems.area_path')->whereNull('crop_problems.closed_at')->whereNull('crop_problems.answered_at')->where('crop_problems.created_at', '<', now()->subDays(2))->groupBy('areas.id', 'areas.name')->selectRaw('areas.id, areas.name, count(*) AS n')->get() as $one) {
                yield ['key' => "crops-help:{$one->id}", 'kind' => 'help', 'area' => $one->id, 'tone' => 'bad', 'picture' => 'spots', 'title' => $one->n === 1 ? "One farmer in {$one->name} waits 2 days for help with a plant." : "{$one->n} farmers in {$one->name} wait 2 days for help with plants.", 'text' => 'Answer the oldest first', 'href' => '/hq/crops/problems'];
            }
        });
        $phone = fn (): PhoneFarm => $this->app->make(PhoneFarm::class);
        foreach (['plot.add' => 'plot', 'planting.add' => 'planting', 'crop.care' => 'care', 'crop.harvest' => 'harvest', 'crop.problem' => 'problem', 'planting.end' => 'end'] as $kind => $about) {
            $parts->work('crops', $kind, fn ($me, $data, $at) => $phone()->do($about, $me, $data, $at));
        }
        $parts->photo('crops', 'problem', fn ($me, string $id) => $phone()->photo($me, $id));
        $parts->news('crops', 'crops', fn ($me) => $phone()->crops($me));
        $parts->facts('crops', 'farm', fn (array $farmers) => $this->app->make(Farm::class)->of($farmers));
        $parts->card('crops', 'farm', fn (string $farmer) => $this->app->make(Farm::class)->of([$farmer], 1)[$farmer] ?? ['plots' => [], 'plantings' => []]);

        $produce = $this->app->make(Produce::class);
        $produce->offer('crops', fn (): array => array_values(Crop::query()->open()->orderBy('created_at')->orderBy('id')->get()->map(fn (Crop $one): array => ['key' => "crop:{$one->id}", 'name' => $one->name, 'picture' => $one->picture, 'unit' => 'kg'])->all()));
        $produce->farm('crops', fn (array $farmers, Carbon $day): array => $this->app->make(Farm::class)->toSell($farmers, $day));

        // A "no" to the place erases the corners of the land too, in the same transaction. Also when the module is off.
        Farmer::saved(function (Farmer $farmer): void {
            if ($farmer->wasChanged('answers') && $farmer->said(Purpose::Place) === false) {
                DB::table('plots')->where('farmer_id', $farmer->id)->whereNotNull('shape')->update(['shape' => null]);
            }
        });
        $wards->number('crops', fn (Area $ward): array => $this->app->make(WardNumbers::class)->numbers($ward));
        $wards->waits('crops', fn (User $me, Area $ward): array => $this->app->make(WardNumbers::class)->waiting($me, $ward));
        $wards->comes('crops', fn (string $path, Carbon $to): array => $this->app->make(WardNumbers::class)->comes($path, $to));
        $wards->call('crops', fn (Area $ward): array => $this->app->make(WardNumbers::class)->calls($ward));
        Event::listen(FarmerMerged::class, fn (FarmerMerged $one) => $this->app->make(Farm::class)->move($one->double, $one->keep));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->job(new CountHarvest)->dailyAt('02:40')->onOneServer();
            $schedule->call(fn () => $this->app->make(MonthParts::class)->prepare('crop_diary'))->name('crop-diary-parts')->daily()->onOneServer();
        });
    }
}
