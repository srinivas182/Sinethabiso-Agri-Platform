<?php

namespace Modules\Partners;

use App\Platform\Field\AlertParts;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use App\Platform\Safety\KeyParts;
use App\Platform\Support\MonthParts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Market\Moved;

class PartnersServiceProvider extends ServiceProvider
{
    public function boot(AlertParts $alerts): void
    {
        app(KeyParts::class)->locked('partner_hooks', ['secret']);
        $on = fn (): bool => app(ModuleManager::class)->isOn('partners');
        Event::listen(Moved::class, function (Moved $one) use ($on): void {
            if ($on()) {
                app(Outbox::class)->write($one);
            }
        });
        $alerts->find('partners', function (): iterable {
            foreach (Hook::query()->with('partner')->whereNotNull('off_at')->limit(50)->get() as $one) {
                yield ['key' => "partner-off:{$one->id}", 'kind' => 'partners', 'area' => Area::nation()->id, 'tone' => 'bad', 'picture' => 'phone', 'title' => "The computer of {$one->partner->name} does not answer.", 'text' => 'We stopped to tell it about orders', 'href' => "/hq/integrations/partners/{$one->partner_id}", 'right' => 'integrations.manage'];
            }
        });
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) use ($on): void {
            $schedule->call(fn () => app(Outbox::class)->due())->name('partner-sends')->everyMinute()->when($on)->onOneServer()->withoutOverlapping();
            $schedule->call(fn () => app(Outbox::class)->eraseOld())->name('partner-old')->dailyAt('02:10')->onOneServer();
            $schedule->call(fn () => app(MonthParts::class)->prepare('partner_calls'))->name('partner-call-parts')->daily()->onOneServer();
        });
    }
}
