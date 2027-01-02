<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\Field\AlertParts;
use App\Platform\Field\FieldParts;
use App\Platform\Field\LotFacts;
use App\Platform\Field\OddParts;
use App\Platform\Field\ProofParts;
use App\Platform\Field\YesParts;
use App\Platform\Modules\ModuleManager;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Weighing\LotMade;
use Modules\Weighing\Went;

class MarketServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singletonIf(Went::class);
    }

    public function boot(FieldParts $parts, AlertParts $alerts, YesParts $yes, ProofParts $proofs, OddParts $odd, Went $went, LotFacts $lots): void
    {
        $yes->add('market', 'sale-price', 'Prices for buyers', 'The payment approver', AskSalePrices::class);
        $yes->add('market', 'limit', 'What a buyer may owe', 'The payment approver', AskLimits::class);
        $yes->add('market', 'contract', 'Contracts with buyers', 'The payment approver', AskContracts::class);
        $yes->add('market', 'buyer', 'New buyers', 'The market manager', AskBuyers::class);
        $yes->add('market', 'claim', 'Food that was not good', 'The market manager', AskClaims::class);
        $lots->tell('market', function (array $load): array {
            $why = DB::table('market_offers')->where('number', $load['number'])->where('state', 'stopped')->value('why');

            return $why === null ? [] : [['key' => 'stopped', 'picture' => 'rotten', 'title' => 'Do not eat this', 'text' => (string) $why, 'ok' => false]];
        });
        $proofs->add('market', 'sale', 'Sales', 'shop', SaleProof::class);
        $odd->find('market', fn (): iterable => $this->app->make(Odd::class)->find());
        $alerts->find('market', fn (): iterable => $this->app->make(Warnings::class)->find());
        $parts->worker('market', 'deliveries.write');
        foreach (['load', 'hand', 'closed'] as $about) {
            $parts->work('market', "bring.{$about}", fn ($me, $data, $at) => $this->app->make(PhoneDrives::class)->do($about, $me, $data, $at));
        }
        $parts->news('market', 'bring', fn (User $me) => $this->app->make(PhoneDrives::class)->news($me));
        $went->know('market', fn (array $lots): array => $this->went($lots));
        Event::listen(LotMade::class, function (LotMade $one): void {
            if ($this->app->make(ModuleManager::class)->isOn('market')) {
                $this->app->make(Stock::class)->offer($one->lot, $one->place);
            }
        });
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $zone = (string) config('tshala.zone');
            $on = fn (): bool => $this->app->make(ModuleManager::class)->isOn('market');
            $schedule->call(fn () => $this->app->make(Stock::class)->night())->name('market-night')->dailyAt('00:20')->timezone($zone)->when($on)->onOneServer();
            $schedule->call(fn () => $this->app->make(Joining::class)->eraseOld())->name('market-old-buyers')->dailyAt('03:50')->timezone($zone)->when($on)->onOneServer();
            // A second time, when the first one was lost with a server. Nobody gets an order twice.
            $schedule->call(function (): void {
                // What was promised for months comes before what somebody only likes to have.
                $this->app->make(Contracts::class)->orders();
                $this->app->make(Orders::class)->weekly();
            })->name('market-weekly')->twiceDaily(4, 7)->timezone($zone)->when($on)->onOneServer();
        });
    }

    /**
     * @param  list<string>  $lots
     * @return array<string, array{kind: string, place: string}>
     */
    private function went(array $lots): array
    {
        $all = [];
        foreach (DB::table('market_picks')->join('market_orders', 'market_orders.id', '=', 'market_picks.order_id')->join('buyers', 'buyers.id', '=', 'market_orders.buyer_id')->join('areas', 'areas.id', '=', 'buyers.area_id')->whereIn('offer', $lots)->where('market_orders.state', 'done')->where('got', '>', 0)
            ->groupBy('offer', 'buyers.kind', 'areas.name')->orderByRaw('sum(got)')->selectRaw('offer, buyers.kind, areas.name AS place')->get() as $one) {
            // The last one is the largest.
            $all[$one->offer] = ['kind' => $one->kind, 'place' => $one->place];
        }

        return $all;
    }
}
