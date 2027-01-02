<?php

namespace Modules\PhotoAi;

use App\Platform\Field\FieldParts;
use App\Platform\Privacy\PersonData;
use App\Platform\Safety\KeyParts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Crops\PhotoKept;
use Modules\Farmers\FarmerMerged;

class PhotoAiServiceProvider extends ServiceProvider
{
    public function boot(FieldParts $parts): void
    {
        app(KeyParts::class)->locked('photo_looks', ['token']);
        MyData::add(app(PersonData::class));
        $ai = fn (): PhotoAi => app(PhotoAi::class);
        $parts->besideProblems('photo-ai', fn (array $problems) => $ai()->beside($problems));
        $parts->work('photo-ai', 'photo.ask', fn ($me, $data) => $ai()->fromPhone('ask', $me, $data));
        $parts->work('photo-ai', 'photo.decide', fn ($me, $data) => $ai()->fromPhone('decide', $me, $data));
        $parts->news('photo-ai', 'photoAi', fn ($me) => $ai()->news($me));
        $parts->facts('photo-ai', 'seen', fn (array $farmers) => $ai()->facts($farmers));
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(fn () => $ai()->eraseTheRest())->name('photo-ai:erase')->dailyAt('02:40')->onOneServer());
        Event::listen(PhotoKept::class, fn (PhotoKept $one) => $ai()->arrived($one->problem));
        Event::listen(FarmerMerged::class, fn (FarmerMerged $one) => DB::table('photo_looks')->where('farmer_id', $one->double->id)->update(['farmer_id' => $one->keep->id]));
    }
}
