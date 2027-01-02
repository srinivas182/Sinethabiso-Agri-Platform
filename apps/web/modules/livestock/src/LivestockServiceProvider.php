<?php

namespace Modules\Livestock;

use App\Models\User;
use App\Platform\Field\AlertParts;
use App\Platform\Field\FieldParts;
use App\Platform\Field\Produce;
use App\Platform\Field\WardParts;
use App\Platform\People\Area;
use App\Platform\Privacy\PersonData;
use App\Platform\Support\MonthParts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Farmers\FarmerMerged;

class LivestockServiceProvider extends ServiceProvider
{
    public function boot(FieldParts $parts, WardParts $wards, AlertParts $alerts): void
    {
        MyData::add(app(PersonData::class));
        $alerts->find('livestock', function (): iterable {
            // Two days is what we promise.
            foreach (DB::table('animal_problems')->join('areas', 'areas.path', '=', 'animal_problems.area_path')->whereNull('animal_problems.closed_at')->whereNull('animal_problems.answered_at')->where('animal_problems.created_at', '<', now()->subDays(2))->groupBy('areas.id', 'areas.name')->selectRaw('areas.id, areas.name, count(*) AS n')->get() as $one) {
                yield ['key' => "livestock-help:{$one->id}", 'kind' => 'help', 'area' => $one->id, 'tone' => 'bad', 'picture' => 'sick', 'title' => $one->n === 1 ? "One farmer in {$one->name} waits 2 days for help with animals." : "{$one->n} farmers in {$one->name} wait 2 days for help with animals.", 'text' => 'Answer the oldest first', 'href' => '/hq/animals/problems'];
            }
        });
        $phone = fn (): PhoneAnimals => app(PhoneAnimals::class);
        foreach (['add', 'day', 'medicine', 'problem', 'end'] as $about) {
            $parts->work('livestock', "animals.{$about}", fn ($me, $data) => $phone()->do($about, $me, $data));
        }
        $parts->photo('livestock', 'animal', fn ($me, string $id) => $phone()->photo($me, $id));
        $parts->news('livestock', 'animals', fn ($me) => $phone()->news($me));
        $parts->facts('livestock', 'animals', fn (array $farmers) => app(Animals::class)->of($farmers));
        $parts->card('livestock', 'animals', fn (string $farmer) => app(Animals::class)->of([$farmer], 1)[$farmer] ?? []);
        $produce = app(Produce::class);
        $produce->offer('livestock', function (): array {
            $all = [];
            foreach (Kind::query()->open()->orderBy('created_at')->orderBy('id')->get() as $one) {
                if ($one->laysEggs()) {
                    $all[] = ['key' => "eggs:{$one->id}", 'name' => ['en' => "Eggs, {$one->name['en']}"], 'picture' => 'egg', 'unit' => 'eggs'];
                }
                $all[] = ['key' => "meat:{$one->id}", 'name' => $one->name, 'picture' => $one->picture, 'unit' => 'kg'];
            }

            return $all;
        });
        $produce->farm('livestock', fn (array $farmers, Carbon $day): array => app(Animals::class)->toSell($farmers, $day));
        $wards->number('livestock', fn (Area $ward): array => app(WardNumbers::class)->numbers($ward));
        $wards->waits('livestock', fn (User $me, Area $ward): array => app(WardNumbers::class)->waiting($me, $ward));
        $wards->comes('livestock', fn (string $path, Carbon $to): array => app(WardNumbers::class)->comes($path, $to));
        $wards->call('livestock', fn (Area $ward): array => app(WardNumbers::class)->calls($ward));
        Event::listen(FarmerMerged::class, fn (FarmerMerged $one) => app(Animals::class)->move($one->double, $one->keep));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->job(new CountAnimals)->dailyAt('03:10')->onOneServer();
            $schedule->call(fn () => app(MonthParts::class)->prepare('animal_diary'))->name('animal-diary-parts')->daily()->onOneServer();
        });
    }
}
