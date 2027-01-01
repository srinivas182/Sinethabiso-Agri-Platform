<?php

namespace Modules\Alerts;

use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Each morning: what is due today. On Monday the week, on the first of a month the month, and four times a year the quarter. */
class SendReports implements ShouldQueue
{
    use Queueable;

    public function handle(ModuleManager $modules): void
    {
        if (! $modules->isOn('alerts')) {
            return;
        }
        $now = Reports::now();
        $due = array_keys(array_filter(['week' => $now->isMonday(), 'month' => $now->day === 1, 'quarter' => $now->day === 1 && $now->month % 3 === 1]));
        foreach (array_intersect(['month', 'quarter'], $due) as $every) {
            Area::query()->where('level', '!=', 'ward')->whereNull('closed_at')->select('id')->lazyById(200)->each(fn (Area $one) => KeepReport::dispatch($one->id, $every));
        }
        $today = $now->toDateString();
        DB::table('report_orders')->whereIn('every', $due)->where(fn ($query) => $query->whereNull('last_on')->orWhere('last_on', '<', $today))->select('id')->orderBy('id')->lazyById(500)->each(fn (object $one) => SendReport::dispatch($one->id, $today));
    }
}
