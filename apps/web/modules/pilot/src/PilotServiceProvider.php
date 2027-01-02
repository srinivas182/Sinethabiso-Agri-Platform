<?php

namespace Modules\Pilot;

use App\Platform\Modules\ModuleManager;
use App\Platform\Privacy\PersonData;
use App\Platform\Screens\Badges;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class PilotServiceProvider extends ServiceProvider
{
    public function boot(PersonData $data, Badges $badges): void
    {
        $data->add('pilot', 'How your weeks were', 'glad', [], [
            ["SELECT to_char(p.created_at, 'FMDD FMMonth YYYY') AS day, CASE p.easy WHEN 'easy' THEN 'easy' WHEN 'so' THEN 'not too hard' ELSE 'hard' END AS easy FROM pilot_answers p JOIN farmers f ON f.user_id = p.person_id WHERE f.id = ? ORDER BY p.created_at DESC", 'On {day} you said that the week was {easy}.'],
        ], function (string $id): void {
            DB::table('pilot_answers')->whereIn('person_id', DB::table('farmers')->where('id', $id)->whereNotNull('user_id')->select('user_id'))->delete();
        }, 'What you said about your weeks');
        // Only a small number on the pages: is there a question for this person?
        $badges->add('asksWeek', function (): bool {
            $me = auth()->user();
            if ($me === null || ! app(ModuleManager::class)->isOn('pilot')) {
                return false;
            }
            $asks = app(Pilots::class)->asks($me);

            return $asks !== null && ! $asks[3];
        });
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(function (): void {
                if (app(ModuleManager::class)->isOn('pilot')) {
                    Pilot::query()->where('state', 'runs')->get()->each(fn (Pilot $one) => app(Count::class)->keep($one));
                }
            })->name('pilot-count')->cron('50 5,11,17,23 * * *')->onOneServer();
            // A year after the end nobody needs the single answers any more. The sums of the weeks stay.
            $schedule->call(fn () => DB::table('pilot_answers')->whereIn('pilot_id', DB::table('pilots')->where('state', 'over')->where('decided_at', '<', now()->subYear())->select('id'))->delete())->name('pilot-forget')->dailyAt('02:55')->onOneServer();
        });
    }
}
