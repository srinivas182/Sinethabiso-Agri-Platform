<?php

namespace Modules\Privacy;

use App\Platform\Field\AlertParts;
use App\Platform\Field\FieldParts;
use App\Platform\People\Area;
use App\Platform\Settings\Settings;
use App\Platform\Start\StartParts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Farmers\FarmerMerged;

class PrivacyServiceProvider extends ServiceProvider
{
    public function boot(FieldParts $parts, AlertParts $alerts): void
    {
        $this->app->make(StartParts::class)->need('privacy', 'officer', 'Privacy officer', 'The law wants this person registered with the Information Regulator', '/hq/privacy', 'you', fn (): bool => ($this->app->make(Paper::class)->officer()['registered'] ?? null) !== null);
        $this->app->make(StartParts::class)->need('farmers', 'consent', 'Words of the four questions', 'A lawyer reads what farmers say yes to', '/hq/privacy/outside', 'a lawyer', fn (): bool => $this->app->make(Settings::class)->get('consent.checked') !== null);
        $parts->work('privacy', 'privacy.ask', fn ($me, $data) => $this->app->make(PhoneRights::class)->ask($me, $data));
        // Tells the phone of an officer that it can take such a request.
        $parts->news('privacy', 'rights', fn () => ['on', fn () => true]);
        $alerts->find('privacy', function (): iterable {
            $nation = Area::nation()->id;
            foreach (Ask::query()->whereIn('state', ['open'])->where('due_on', '<=', today()->addDays(7))->orderBy('due_on')->limit(200)->get() as $one) {
                $late = $one->due_on->lt(today());
                yield ['key' => "privacy:{$one->id}", 'kind' => 'privacy', 'area' => $nation, 'right' => 'privacy.manage', 'tone' => $late ? 'bad' : 'wait', 'picture' => 'stamp', 'title' => $late ? "The answer to {$one->number} is late." : "Answer {$one->number} before {$one->due_on->format('j F')}.", 'text' => 'The law gives us 30 days', 'href' => "/hq/privacy/{$one->id}"];
            }
            foreach (Breach::query()->whereNull('regulator_at')->whereNull('closed_at')->limit(50)->get() as $one) {
                yield ['key' => "breach:{$one->id}", 'kind' => 'privacy', 'area' => $nation, 'right' => 'privacy.manage', 'tone' => 'bad', 'picture' => 'call', 'title' => "The regulator does not know about {$one->number} yet.", 'text' => 'Report it as soon as you can', 'href' => "/hq/privacy/breaches/{$one->id}"];
            }
        });
        Event::listen(FarmerMerged::class, fn (FarmerMerged $one) => DB::table('privacy_requests')->where('farmer_id', $one->double->id)->where(fn ($query) => $query->where('kind', '<>', 'erase')->orWhereNotIn('state', ['open', 'agreed']))->update(['farmer_id' => $one->keep->id]));
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(fn () => $this->app->make(Rights::class)->eraseWhoWaited())->name('privacy-erase')->dailyAt('03:10')->onOneServer());
    }
}
