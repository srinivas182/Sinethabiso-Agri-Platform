<?php

namespace Modules\Support;

use App\Platform\Field\AlertParts;
use App\Platform\People\Area;
use App\Platform\Privacy\PersonData;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class SupportServiceProvider extends ServiceProvider
{
    public function boot(AlertParts $alerts, PersonData $data): void
    {
        MyData::add($data);
        $alerts->find('support', function (): iterable {
            $n = Call::query()->where('state', 'open')->where('created_at', '<', now()->subDay())->count();
            if ($n > 0) {
                yield ['key' => 'support:late', 'kind' => 'support', 'area' => Area::nation()->id, 'right' => 'support.help', 'tone' => 'bad', 'picture' => 'call', 'title' => $n === 1 ? 'One person waits longer than a day for a call.' : "{$n} people wait longer than a day for a call.", 'text' => 'Call the oldest first', 'href' => '/hq/support'];
            }
        });
        // Calls hold a name and a phone. A year is enough to learn from them.
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(function (): void {
            DB::table('support_calls')->where('created_at', '<', now()->subYear())->delete();
            DB::table('support_looks')->where('created_at', '<', now()->subYears(2))->delete();
        })->name('support-forget')->dailyAt('02:50')->onOneServer());
    }
}
