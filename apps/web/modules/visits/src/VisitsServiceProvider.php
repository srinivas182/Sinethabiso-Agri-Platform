<?php

namespace Modules\Visits;

use App\Platform\Field\AlertParts;
use App\Platform\Field\FieldParts;
use App\Platform\Field\WardParts;
use App\Platform\Privacy\PersonData;
use App\Platform\Support\MonthParts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Farmers\FarmerMerged;

class VisitsServiceProvider extends ServiceProvider
{
    public function boot(FieldParts $parts, WardParts $wards, AlertParts $alerts): void
    {
        MyData::add($this->app->make(PersonData::class));
        $alerts->find('visits', function (): iterable {
            $today = today()->toDateString();
            // Who leads the ward hears it once for all jobs, and who has the job hears it too.
            foreach (DB::table('tasks')->join('areas', 'areas.id', '=', 'tasks.area_id')->whereNull('done_at')->whereNull('cancelled_at')->where('due_on', '<', $today)->groupBy('tasks.area_id', 'areas.name')->selectRaw('tasks.area_id, areas.name, count(*) AS n, min(due_on) AS first')->get() as $one) {
                yield ['key' => "late:{$one->area_id}", 'kind' => 'late', 'area' => $one->area_id, 'tone' => 'wait', 'picture' => 'call', 'title' => $one->n === 1 ? "One job is late in {$one->name}." : "{$one->n} jobs are late in {$one->name}.", 'text' => 'Call, or give it to somebody else', 'href' => '/hq/jobs?show=late'];
            }
            foreach (DB::table('tasks')->whereNull('done_at')->whereNull('cancelled_at')->where('due_on', '<', $today)->groupBy('for_id')->selectRaw('for_id, min(area_id::text) AS area_id, count(*) AS n')->get() as $one) {
                yield ['key' => 'mine:late', 'kind' => 'late', 'area' => $one->area_id, 'for' => $one->for_id, 'tone' => 'wait', 'picture' => 'boots', 'title' => $one->n === 1 ? 'One of your jobs is late.' : "{$one->n} of your jobs are late.", 'text' => 'Do it today, or say why not', 'href' => '/hq/jobs'];
            }
        });
        $rounds = fn (): Rounds => $this->app->make(Rounds::class);
        $parts->work('visits', 'visit.add', fn ($me, $data, $at) => $rounds()->fromPhone('visit', $me, $data, $at));
        $parts->work('visits', 'job.done', fn ($me, $data, $at) => $rounds()->fromPhone('job', $me, $data, $at));
        $parts->news('visits', 'round', fn ($me) => $rounds()->news($me));
        $parts->facts('visits', 'visit', fn (array $farmers) => $rounds()->facts($farmers));
        $parts->card('visits', 'visits', fn (string $farmer) => Visit::where('farmer_id', $farmer)->where('visited_on', '>', today()->subYears(2))->orderByDesc('visited_on')->orderByDesc('visited_at')->limit(3)->get()->map(fn (Visit $one) => $one->toPage())->all());
        $wards->number('visits', fn ($ward) => $rounds()->numbers($ward));
        $wards->waits('visits', fn ($me, $ward) => $rounds()->waiting($me, $ward));
        Event::listen(FarmerMerged::class, fn (FarmerMerged $one) => $rounds()->move($one->double, $one->keep));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => $this->app->make(MonthParts::class)->prepare('visits'))->name('visits-parts')->daily()->onOneServer();
        });
    }
}
