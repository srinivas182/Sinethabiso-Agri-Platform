<?php

namespace Modules\Payments;

use App\Models\User;
use App\Platform\Field\AlertParts;
use App\Platform\Field\Audiences;
use App\Platform\Field\FieldParts;
use App\Platform\Field\Numbers;
use App\Platform\Field\OddParts;
use App\Platform\Field\OwnFacts;
use App\Platform\Field\Produce;
use App\Platform\Field\ProofParts;
use App\Platform\Field\WardParts;
use App\Platform\Field\YesParts;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\Privacy\PersonData;
use App\Platform\Safety\KeyParts;
use App\Platform\Start\StartParts;
use App\Platform\Support\MonthParts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Modules\Farmers\FarmerMerged;
use Modules\Weighing\Locks;
use Modules\Weighing\Weighed;
use Modules\Weighing\Weighing;

class PaymentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Prices::class);
        $this->app->singletonIf(Locks::class);
    }

    public function boot(FieldParts $parts, WardParts $wards, AlertParts $alerts, Audiences $audiences, Produce $produce, Locks $locks, YesParts $yes, ProofParts $proofs, OddParts $odd, OwnFacts $own, Numbers $asked): void
    {
        $keys = app(KeyParts::class);
        $keys->locked('pay_ways', ['details'], function (array $open, object $row, string $key): array {
            $details = (array) json_decode((string) $open['details'], true);

            return ($details['number'] ?? '') === '' ? [] : ['hash' => Ways::print($row->kind, $details, $key)];
        });
        // What two people agreed to is sealed with the old key. A list in between is finished or sent back first.
        $keys->waits(function (): ?string {
            $open = DB::table('pay_runs')->whereIn('state', ['asks', 'agreed', 'sending'])->count();

            return $open === 0 ? null : ($open === 1 ? '1 payment list is' : "{$open} payment lists are").' on the way. Finish or send back first.';
        });
        app(StartParts::class)->need('payments', 'prices', 'Prices for farmers', 'Two people agree to each price', '/hq/money/prices', 'you', fn (): bool => DB::table('prices')->where('state', 'agreed')->exists());
        MyData::add(app(PersonData::class));
        $own->tell('payments', 'money', '/my/money', fn (string $farmer, string $language): array => app(Money::class)->told($farmer, $language));
        foreach (['owed' => ['Money for farmers, not paid yet', 'owe owed unpaid waiting', 'is for farmers in {area} and not paid yet.'], 'paid' => ['Paid this month', 'paid pay payments spent', 'was paid to farmers in {area} this month.']] as $key => [$name, $words, $says]) {
            $asked->add('payments', $key, $name, $words, 'payments.see', 'money', function (Area $area) use ($key, $says): array {
                $cents = DB::table('ward_money')->where('area_path', 'like', $area->path.'%')->sum($key === 'owed' ? 'owed' : 'month');
                $rand = 'R '.number_format((int) $cents / 100, 0, '.', ' ');

                return ['value' => $rand, 'text' => $rand.' '.strtr($says, ['{area}' => $area->name]), 'href' => '/hq/money'];
            });
        }
        $yes->add('payments', 'pay-run', 'Payment lists', 'The payment approver, with 6 numbers', AskRuns::class);
        $yes->add('payments', 'price', 'Prices', 'The payment approver', AskPrices::class);
        $yes->add('payments', 'way', 'Bank details', 'The manager of the area, or the finance manager', AskWays::class);
        PaymentProof::add($proofs);
        $odd->find('payments', fn (): iterable => app(Odd::class)->find());
        foreach (['pay.way' => 'way', 'pay.say' => 'say', 'pay.question' => 'question'] as $kind => $about) {
            $parts->work('payments', $kind, fn ($me, $data) => app(PhoneMoney::class)->do($about, $me, $data));
        }
        $parts->facts('payments', 'money', fn (array $farmers) => app(Money::class)->of($farmers), Money::HELPERS);
        $parts->card('payments', 'money', fn (string $farmer) => app(Money::class)->of([$farmer])[$farmer] ?? null, Money::HELPERS);
        // Tells the phone of an officer that it can ask about money.
        $parts->news('payments', 'money', function (User $me): array {
            $on = app(Access::class)->where($me, 'farmers.write') !== [] ? true : null;

            return [$on === true ? 'on' : 'no', fn () => $on];
        });
        $produce->prices('payments', fn (): array => app(Prices::class)->today());
        // The weight that somebody is paid for stays as it is.
        $locks->add('payments', function (Weighing $slip): ?string {
            return DB::table('paid_slips')->where('slip', $slip->number)->where('weighed_on', $slip->weighed_on->toDateString())->exists() ? 'The money for this slip is on its way or paid. Ask the finance manager.' : null;
        });
        $audiences->add('payments', 'payrun', fn ($query, string $id) => $query->whereIn('farmers.id', DB::table('payments')->where('run_id', $id)->where('state', 'paid')->select('farmer_id')));
        $audiences->add('payments', 'payway', fn ($query, string $id) => $query->whereIn('farmers.id', DB::table('pay_ways')->where('id', $id)->select('farmer_id')));
        $wards->waits('payments', fn (User $me, Area $ward): array => app(Warnings::class)->ward($me, $ward));
        $alerts->find('payments', fn (): iterable => app(Warnings::class)->find());
        Event::listen(Weighed::class, fn (Weighed $one) => CountMoney::dispatch($one->ward)->delay(30));
        Event::listen(FarmerMerged::class, fn (FarmerMerged $one) => app(Ways::class)->merge($one->double, $one->keep));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(function (): void {
                foreach (['payments', 'paid_slips'] as $table) {
                    app(MonthParts::class)->prepare($table);
                }
            })->name('payments-parts')->daily()->onOneServer();
            // A month or a price may have started.
            $schedule->call(fn () => self::recount())->name('payments-count')->dailyAt('01:20')->onOneServer();
        });
    }

    public static function recount(): void
    {
        foreach (array_chunk(DB::table('ward_money')->pluck('area_id')->all(), 500) as $wards) {
            Queue::bulk(array_map(fn (string $ward): object => new CountMoney($ward), $wards));
        }
    }
}
