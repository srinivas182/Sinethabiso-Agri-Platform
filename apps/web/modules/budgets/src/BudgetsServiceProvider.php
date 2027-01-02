<?php

namespace Modules\Budgets;

use App\Models\User;
use App\Platform\Field\AlertParts;
use App\Platform\Field\FieldParts;
use App\Platform\Field\OddParts;
use App\Platform\Field\ProofParts;
use App\Platform\Field\WardParts;
use App\Platform\Field\YesParts;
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
    public function boot(FieldParts $parts, WardParts $wards, AlertParts $alerts, YesParts $yes, ProofParts $proofs, OddParts $odd): void
    {
        $yes->add('budgets', 'cost', 'Costs', 'The manager of the area. Big ones: the payment approver', AskCosts::class);
        $yes->add('budgets', 'budget', 'Budgets', 'The payment approver', AskBudgets::class);
        $yes->add('budgets', 'move', 'Money between pots', 'The payment approver, with 6 numbers', AskMoves::class);
        $yes->add('budgets', 'month', 'Closing a month', 'The payment approver', AskMonths::class);
        $proofs->add('budgets', 'cost', 'Costs', 'receipt', CostProof::class);
        $odd->find('budgets', fn (): iterable => app(Odd::class)->find());
        $phone = fn (): PhoneCosts => app(PhoneCosts::class);
        $parts->worker('budgets', 'costs.write');
        $parts->work('budgets', 'cost.add', fn ($me, $data) => $phone()->add($me, $data));
        $parts->photo('budgets', 'cost', fn ($me, string $id) => $phone()->photo($me, $id));
        $parts->news('budgets', 'costs', fn ($me) => $phone()->news($me));
        $wards->waits('budgets', fn (User $me, Area $ward): array => app(Warnings::class)->ward($me, $ward));
        $alerts->find('budgets', fn (): iterable => app(Warnings::class)->find());
        // In the same transaction as the payments, so that the book never misses one.
        Event::listen(RunMoved::class, function (RunMoved $one): void {
            if (app(ModuleManager::class)->isOn('budgets')) {
                app(FarmerBook::class)->moved($one);
            }
        });
        Event::listen(CameBack::class, function (CameBack $one): void {
            if (app(ModuleManager::class)->isOn('budgets')) {
                app(FarmerBook::class)->cameBack($one);
            }
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(function (): void {
                foreach (['bookings', 'bank_lines'] as $table) {
                    app(MonthParts::class)->prepare($table);
                }
            })->name('accounts-parts')->daily()->onOneServer();
        });
    }
}
