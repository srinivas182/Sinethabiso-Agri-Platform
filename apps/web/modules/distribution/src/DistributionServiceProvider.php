<?php

namespace Modules\Distribution;

use App\Models\User;
use App\Platform\Field\AlertParts;
use App\Platform\Field\Audiences;
use App\Platform\Field\FieldParts;
use App\Platform\Field\OwnFacts;
use App\Platform\Field\WardParts;
use App\Platform\People\Area;
use App\Platform\Privacy\PersonData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Farmers\FarmerMerged;
use Modules\Nursery\BatchStopped;

class DistributionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Things::class);
    }

    public function boot(FieldParts $parts, WardParts $wards, AlertParts $alerts, Audiences $audiences, OwnFacts $own): void
    {
        MyData::add($this->app->make(PersonData::class));
        $own->tell('distribution', 'plants', '/my/seedlings', fn (string $farmer, string $language): array => $this->app->make(PhoneGiving::class)->told($farmer, $language));
        $phone = fn (): PhoneGiving => $this->app->make(PhoneGiving::class);
        foreach (['trip.load' => 'load', 'trip.give' => 'give', 'trip.stop' => 'stop', 'wish.add' => 'wish', 'wish.gone' => 'unwish', 'plants.planted' => 'planted', 'plants.died' => 'died'] as $kind => $about) {
            $parts->work('distribution', $kind, fn ($me, $data, $at) => $phone()->do($about, $me, $data, $at));
        }
        $parts->worker('distribution', 'deliveries.write');
        $parts->news('distribution', 'trips', fn ($me) => $phone()->trips($me));
        $parts->news('distribution', 'things', fn ($me) => $phone()->things($me));
        $parts->facts('distribution', 'plants', fn (array $farmers) => $phone()->of($farmers));
        $parts->card('distribution', 'plants', fn (string $farmer) => $phone()->of([$farmer])[$farmer] ?? ['wishes' => [], 'plants' => []]);

        // Messages that are only for the people of one stop, or for who got plants of one batch.
        $audiences->add('distribution', 'stop', fn ($query, string $id) => $query->whereIn('farmers.id', DB::table('allotments')->where('stop_id', $id)->where('state', 'set')->select('farmer_id')));
        $audiences->add('distribution', 'batch', fn ($query, string $id) => $query->whereIn('farmers.id', DB::table('allotments')->where('batch_id', $id)->where('state', 'given')->select('farmer_id')));

        $wards->waits('distribution', fn (User $me, Area $ward): array => $this->app->make(Warnings::class)->ward($me, $ward));
        $alerts->find('distribution', fn (): iterable => $this->app->make(Warnings::class)->find());
        Event::listen(BatchStopped::class, fn (BatchStopped $one) => $this->app->make(Giving::class)->stopped($one->by, $one->batches));
        Event::listen(FarmerMerged::class, fn (FarmerMerged $one) => $this->app->make(Giving::class)->merge($one->double, $one->keep));
    }
}
