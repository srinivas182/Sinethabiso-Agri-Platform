<?php

namespace Modules\Dashboards;

use App\Platform\Field\AlertParts;
use App\Platform\Field\Numbers;
use App\Platform\Field\WardParts;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class DashboardsServiceProvider extends ServiceProvider
{
    private const ASKED = "jsonb_exists_all(answers, ARRAY['photo','place','messages','share'])";

    public function boot(WardParts $parts, AlertParts $alerts, Numbers $asked): void
    {
        AskedNumbers::add($asked);
        $farmers = fn (Area $ward) => DB::table('farmers')->where('area_path', 'like', $ward->path.'%')->whereNull('left_at')->whereNull('merged_into');
        $parts->number('farmers', function (Area $ward) use ($farmers): array {
            $row = $farmers($ward)->selectRaw('count(*) AS farmers, count(*) FILTER (WHERE '.self::ASKED.') AS asked, count(*) FILTER (WHERE created_at > ?) AS new_week, max(updated_at) AS last', [now()->subWeek()])->first();

            return ['farmers' => (int) $row?->farmers, 'asked' => (int) $row?->asked, 'new_week' => (int) $row?->new_week, 'quiet' => ($row->last ?? null) === null ? 0 : (int) Carbon::parse($row->last)->diffInDays(now(), true), 'officers' => Assignment::query()->now()->where('area_id', $ward->id)->where('role', 'field-officer')->count()];
        });
        $parts->waits('farmers', function ($me, Area $ward) use ($farmers): array {
            $open = $farmers($ward)->whereRaw('NOT '.self::ASKED)->count();

            return $open === 0 ? [] : [['key' => 'consent', 'picture' => 'mic', 'tone' => 'good', 'title' => $open === 1 ? 'One farmer was not asked everything' : "{$open} farmers were not asked everything", 'text' => 'Photo, place, messages and sharing', 'href' => "/hq/farmers?show=ask&area={$ward->id}"]];
        });

        $alerts->find('dashboards', fn (): iterable => $this->app->make(FindWrong::class)->all());

        // Every ward once an hour. Who looks at one ward gets it counted at that moment.
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->job(new CountWard)->hourlyAt(25)->onOneServer());
    }
}
