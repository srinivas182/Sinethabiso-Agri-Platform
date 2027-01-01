<?php

namespace Modules\Budgets;

use App\Models\User;
use App\Platform\Field\AlertParts;
use App\Platform\Field\FieldParts;
use App\Platform\Field\WardParts;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use App\Platform\Support\MonthParts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Payments\CameBack;
use Modules\Payments\RunMoved;

class BudgetsServiceProvider extends ServiceProvider
{
    public function boot(FieldParts $parts, WardParts $wards, AlertParts $alerts): void
    {
        $phone = fn (): PhoneCosts => $this->app->make(PhoneCosts::class);
        $parts->worker('budgets', 'costs.write');
        $parts->work('budgets', 'cost.add', fn ($me, $data) => $phone()->add($me, $data));
        $parts->photo('budgets', 'cost', fn ($me, string $id) => $phone()->photo($me, $id));
        $parts->news('budgets', 'costs', fn ($me) => $phone()->news($me));
        $wards->waits('budgets', fn (User $me, Area $ward): array => $this->app->make(Warnings::class)->ward($me, $ward));
        $alerts->find('budgets', fn (): iterable => $this->app->make(Warnings::class)->find());
        // In the same transaction as the payments, so that the book never misses one.
        Event::listen(RunMoved::class, function (RunMoved $one): void {
            if ($this->app->make(ModuleManager::class)->isOn('budgets')) {
                $this->app->make(FarmerBook::class)->moved($one);
            }
        });
        Event::listen(CameBack::class, function (CameBack $one): void {
            if ($this->app->make(ModuleManager::class)->isOn('budgets')) {
                $this->app->make(FarmerBook::class)->cameBack($one);
            }
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(function (): void {
                foreach (['bookings', 'bank_lines'] as $table) {
                    $this->app->make(MonthParts::class)->prepare($table);
                }
            })->name('accounts-parts')->daily()->onOneServer();
        });
    }
}
