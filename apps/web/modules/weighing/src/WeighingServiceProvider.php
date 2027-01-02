<?php

namespace Modules\Weighing;

use App\Models\User;
use App\Platform\Field\FieldParts;
use App\Platform\Field\OddParts;
use App\Platform\Field\OwnFacts;
use App\Platform\Field\ProofParts;
use App\Platform\Field\WardParts;
use App\Platform\Field\YesParts;
use App\Platform\People\Area;
use App\Platform\Privacy\PersonData;
use App\Platform\Support\MonthParts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Farmers\FarmerMerged;

class WeighingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singletonIf(Locks::class);
        $this->app->singletonIf(Went::class);
    }

    public function boot(FieldParts $parts, WardParts $wards, YesParts $yes, ProofParts $proofs, OddParts $odd, OwnFacts $own): void
    {
        MyData::add($this->app->make(PersonData::class));
        $own->tell('weighing', 'slips', '/my/slips', fn (string $farmer, string $language): array => Weighing::query()->where('farmer_id', $farmer)->where('weighed_on', '>=', today()->subYear()->toDateString())->orderByDesc('weighed_on')->orderByDesc('weighed_at')->limit(2)->get()
            ->map(fn (Weighing $one): array => ['picture' => $one->picture, 'key' => $one->unit === 'kg' ? 'farmer.ask.slip' : 'farmer.ask.slip-pieces', 'blanks' => ['n' => rtrim(rtrim(number_format((float) $one->net, 1, ',', ' '), '0'), ','), 'name' => $one->name[$language] ?? $one->name['en'], 'day' => $one->weighed_on->locale($language)->isoFormat('dddd D MMMM')]])->all());
        $yes->add('weighing', 'weight', 'Changes of a weight', 'The manager of the area', AskChanges::class);
        $proofs->add('weighing', 'slip', 'Slips', 'scale', SlipProof::class);
        $odd->find('weighing', fn (): iterable => $this->app->make(Odd::class)->find());
        $phone = fn (): PhoneScale => $this->app->make(PhoneScale::class);
        foreach (['add', 'grade', 'change'] as $about) {
            $parts->work('weighing', "weigh.{$about}", fn ($me, $data, $at) => $phone()->do($about, $me, $data, $at));
        }
        $parts->photo('weighing', 'slip', fn ($me, string $number) => $phone()->photo($me, $number));
        $parts->news('weighing', 'weighing', fn ($me) => $phone()->news($me));
        $parts->facts('weighing', 'slips', fn (array $farmers) => $this->app->make(Scale::class)->of($farmers));
        $parts->card('weighing', 'slips', fn (string $farmer) => $this->app->make(Scale::class)->of([$farmer])[$farmer] ?? []);
        // Who works with the app, and whose farmers must be on the phone.
        $parts->worker('weighing', 'weights.write', farmers: true);
        $parts->worker('weighing', 'weights.grade');
        $wards->number('weighing', fn (Area $ward): array => $this->app->make(WardNumbers::class)->numbers($ward));
        $wards->came('weighing', fn (string $path, Carbon $from, Carbon $to): array => $this->app->make(WardNumbers::class)->came($path, $from, $to));
        $wards->waits('weighing', fn (User $me, Area $ward): array => $this->app->make(WardNumbers::class)->waiting($me, $ward));
        Event::listen(FarmerMerged::class, fn (FarmerMerged $one) => $this->app->make(Scale::class)->move($one->double, $one->keep));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => $this->app->make(MonthParts::class)->prepare('weighings'))->name('weighing-parts')->daily()->onOneServer();
        });
    }
}
