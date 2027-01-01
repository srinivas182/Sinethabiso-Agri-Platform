<?php

namespace Modules\Alerts;

use App\Platform\Field\AlertParts;
use App\Platform\Modules\ModuleManager;
use App\Platform\Settings\Settings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

class AlertsServiceProvider extends ServiceProvider
{
    public function boot(AlertParts $alerts): void
    {
        // The bell on every page of the office.
        Inertia::share('bell', fn (): ?int => ($me = request()->user()) === null || ! $this->app->make(ModuleManager::class)->isOn('alerts') ? null : Alert::query()->openFor($me)->whereNull('seen_at')->count());

        $alerts->find('alerts', fn (): iterable => $this->missing());
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $zone = (string) config('tshala.zone');
            // The wards are counted at 25 past.
            $schedule->job(new FindAlerts)->hourlyAt(40)->onOneServer();
            $schedule->job(new TellPeople('day'))->weekdays()->dailyAt('07:00')->timezone($zone)->onOneServer();
            $schedule->job(new SendReports)->dailyAt('06:10')->timezone($zone)->onOneServer();
        });
    }

    /**
     * From Tuesday on the ward hears that its week is missing, and from Thursday on the region too.
     *
     * @return iterable<array<string, mixed>>
     */
    private function missing(): iterable
    {
        $since = $this->app->make(Settings::class)->get('reports.since');
        $week = Reports::week()->toDateString();
        $day = Reports::now()->dayOfWeekIso;
        if ($since === null || $week < $since || $day < 2) {
            return;
        }
        $wards = DB::table('areas')->where('level', 'ward')->whereNull('closed_at')->where('created_at', '<', Carbon::parse($week)->addWeek())
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('ward_reports')->whereColumn('ward_reports.area_id', 'areas.id')->where('week', $week))
            ->orderBy('id')->select(['id', 'name', 'parent_id'])->lazy(500);
        $regions = [];
        foreach ($wards as $one) {
            yield ['key' => "report:{$one->id}:{$week}", 'kind' => 'report', 'area' => $one->id, 'here' => true, 'tone' => 'wait', 'picture' => 'slip', 'title' => "The week of {$one->name} is not sent.", 'text' => 'It takes two minutes. The numbers are there already', 'href' => "/hq/reports/week/{$one->id}"];
            $regions[$one->parent_id] = ($regions[$one->parent_id] ?? 0) + 1;
        }
        if ($day >= 4) {
            // One line for the region, however many wards are late.
            foreach ($regions as $region => $n) {
                yield ['key' => "reports:{$region}:{$week}", 'kind' => 'report', 'area' => (string) $region, 'tone' => 'wait', 'picture' => 'slip', 'title' => $n === 1 ? 'One ward did not send its week.' : "{$n} wards did not send their week.", 'text' => 'Call them', 'href' => '/hq/reports'];
            }
        }
    }
}
