<?php

use App\Models\User;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Modules\Crops;
use Modules\Farmers\Farmers;
use Modules\Market\Buyer;
use Modules\Market\Buyers;
use Modules\Market\Drives;
use Modules\Market\Offer;
use Modules\Market\Order;
use Modules\Market\Orders;
use Modules\Market\SalePrices;
use Modules\Payments\Prices;
use Modules\Weighing\Scale;
use Tests\TestCase;

/** A Wednesday at the market: people, prices for spinach and carrots, and ways to bring, buy and deliver. */
function marketDay(TestCase $t): void
{
    $t->travelTo('2027-02-10 09:00'); // a Wednesday
    Storage::fake();
    foreach (['crops', 'weighing', 'payments', 'budgets', 'alerts', 'approvals', 'market', 'field-app'] as $module) {
        app(ModuleManager::class)->switch($module, true);
    }
    $t->at = places();
    $nation = Area::nation();
    $t->lerato = person('finance-manager', $nation, 'Lerato');
    $t->johan = person('payment-approver', $nation, 'Johan');
    $t->kagiso = person('market-manager', $nation, 'Kagiso');
    $t->sipho = person('field-officer', $t->at['ward'], 'Sipho');
    $t->busi = person('weighing-clerk', $t->at['ward'], 'Busi');
    $t->themba = person('quality-checker', $t->at['ward'], 'Themba');
    $t->sello = person('driver', $t->at['region'], 'Sello');
    app(Crops\StartContent::class)->add();
    Crops\Crop::query()->update(['published_at' => now()]);
    $t->spinach = 'crop:'.Crops\Crop::where('key', 'spinach')->value('id');
    $t->carrot = 'crop:'.Crops\Crop::where('key', 'carrot')->value('id');
    foreach ([$t->spinach, $t->carrot] as $product) {
        app(Prices::class)->ask($t->lerato, $product, ['A' => 1200, 'B' => 900, 'C' => 500], now()->subDays(30));
        app(Prices::class)->decide($t->johan, $product, true, null);
        app(SalePrices::class)->ask($t->kagiso, $product, ['A' => 2000, 'B' => 1500, 'C' => 800], today());
        app(SalePrices::class)->decide($t->johan, $product, true, null);
    }
    /** Food of one new farmer comes over the scale and to the market. */
    $t->bring = function (int $kilos, ?string $product = null, string $grade = 'A', ?Area $ward = null) use ($t): Offer {
        static $n = 0;
        $ward ??= $t->at['ward'];
        $farmer = app(Farmers::class)->add($t->sipho, $ward, ['name' => 'Farmer '.++$n, 'phone' => '082 555 '.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'farms' => ['vegetables']]);
        $slip = app(Scale::class)->weigh($t->busi, $farmer, ['product' => $product ?? $t->spinach, 'crates' => [$kilos + 0.6], 'tare' => 0], now());
        app(Scale::class)->grade($t->themba, $slip, $grade, $grade === 'C' ? 'small' : null);

        return Offer::findOrFail(app(Scale::class)->load($t->busi, $ward, null, $product ?? $t->spinach, $grade)->number);
    };
    $t->buyer = function (string $name, int $limit = 100000000, ?Area $area = null, string $kind = 'shop') use ($t): Buyer {
        static $n = 0;
        [$buyer] = app(Buyers::class)->open($t->kagiso, $area ?? $t->at['region'], ['name' => $name, 'kind' => $kind, 'person' => "{$name} person", 'phone' => '+2782666'.str_pad((string) ++$n, 4, '0', STR_PAD_LEFT), 'email' => null, 'address' => '1 Main Road', 'days' => 7], 0);
        $buyer->update(['limit_cents' => $limit]);

        return $buyer->refresh();
    };
    $t->want = fn (int $amount, ?string $product = null, string $grade = 'A', int $off = 0): array => ['product' => $product ?? $t->spinach, 'grade' => $grade, 'off' => $off, 'amount' => $amount];
    $t->orders = app(Orders::class);
    $t->day = Carbon::parse('2027-02-11');
    $t->who = fn (Buyer $buyer): User => $buyer->people()->sole();
    /** From the booking to the hand-over. */
    $t->deliver = function (Order $order, ?int $got = null, ?string $why = null) use ($t): Order {
        $drive = app(Drives::class)->plan($t->kagiso, ['driver' => $t->sello->id, 'day' => $order->day->toDateString(), 'car' => null, 'orders' => [$order->id]]);
        foreach (app(Drives::class)->loads($drive) as $one) {
            app(Drives::class)->load($t->sello, $drive, $one['number'], $one['amount']);
        }
        app(Drives::class)->hand($t->sello, $order->refresh(), ['lines' => $got === null ? [] : [['id' => $order->lines()->value('id'), 'got' => $got, 'why' => $why]], 'proof' => 'name', 'name' => 'Ayanda', 'sign' => null]);

        return $order->refresh();
    };
}
