<?php

namespace Modules\Approvals;

use App\Platform\Field\AlertParts;
use App\Platform\Field\FieldParts;
use App\Platform\Field\OddParts;
use App\Platform\Field\YesParts;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use App\Platform\People\Nearest;
use App\Platform\People\StandIn;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

class ApprovalsServiceProvider extends ServiceProvider
{
    public function boot(YesParts $yes, AlertParts $alerts, OddParts $odd, FieldParts $parts): void
    {
        $yes->add('approvals', 'stand-in', 'Who stands in', 'A person who manages people in the whole nation', AskStandIns::class);
        $yes->add('approvals', 'rules', 'These rules', 'Another payment approver, or the programme administrator', AskRules::class);
        $odd->find('approvals', fn (): iterable => FindOdd::habits(Area::nation()->id));
        $alerts->find('approvals', fn (): iterable => $this->alerts());
        $parts->worker('approvals', 'costs.agree');
        $parts->work('approvals', 'yes.say', fn ($me, $data) => $this->app->make(PhoneYes::class)->say($me, $data));
        $parts->news('approvals', 'yes', fn ($me) => $this->app->make(PhoneYes::class)->news($me));
        // The number beside "Waits for you", on every page of the office.
        Inertia::share('yes', function () {
            $me = request()->user();

            return $me === null || ! $me->is_staff || ! $this->app->make(ModuleManager::class)->isOn('approvals') ? null
                : array_sum($this->app->make(YesParts::class)->counts($me)) + Point::query()->where('to_id', $me->id)->where('state', 'asked')->count();
        });
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->job(new FindOdd)->dailyAt('02:40')->timezone((string) config('tshala.zone'))->onOneServer();
        });
    }

    /** @return iterable<array<string, mixed>> */
    private function alerts(): iterable
    {
        $hours = $this->app->make(Nearest::class)->hours();
        $nation = Area::nation()->id;
        $names = array_column($this->app->make(YesParts::class)->names(), 'name', 'kind');
        foreach ($this->app->make(YesParts::class)->on() as $kind => $one) {
            foreach ($one->late(now()->subHours($hours)) as $late) {
                $what = $late['n'] === 1 ? 'One thing waits' : "{$late['n']} things wait";
                yield ['key' => "late:{$kind}:{$late['area']}", 'kind' => 'yes', 'area' => $late['area'], 'tone' => 'bad', 'picture' => 'phone', 'title' => "{$what} too long for your yes: {$names[$kind]}.", 'text' => "Longer than {$hours} hours", 'href' => "/hq/yes?kind={$kind}", 'right' => $late['right']];
                // Above the payment approver there is nobody. So whoever leads the nation hears that work stands still.
                if ($late['area'] === $nation) {
                    yield ['key' => "stands:{$kind}", 'kind' => 'yes', 'area' => $nation, 'tone' => 'wait', 'picture' => 'phone', 'title' => "{$what} too long for a yes: {$names[$kind]}.", 'text' => 'Ask the person who decides, or who stands in', 'href' => '/hq/yes/rules'];
                }
            }
        }
        foreach (StandIn::query()->where('state', 'agreed')->where('from_on', '<=', today()->toDateString())->where('to_on', '>=', today()->toDateString())->limit(2000)->get() as $one) {
            yield ['key' => "stand-in:{$one->id}", 'kind' => 'yes', 'area' => $nation, 'for' => $one->person_id, 'tone' => 'wait', 'picture' => 'pair', 'title' => "You say yes for {$one->away_name}.", 'text' => 'Until '.$one->to_on->isoFormat('D MMMM'), 'href' => '/hq/yes'];
        }
        foreach (Point::query()->where('state', 'asked')->limit(2000)->get() as $one) {
            $late = $one->due_on->lt(today());
            yield ['key' => "audit:{$one->id}", 'kind' => 'yes', 'area' => $nation, 'for' => $one->to_id, 'tone' => $late ? 'bad' : 'wait', 'picture' => 'stamp', 'title' => "The auditor asks: {$one->title}", 'text' => ($late ? 'The day is over: ' : 'Until ').$one->due_on->isoFormat('D MMMM'), 'href' => "/hq/audit/points/{$one->id}"];
        }
    }
}
