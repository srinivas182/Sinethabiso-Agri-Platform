<?php

use App\Platform\Field\FieldParts;
use App\Platform\Field\Produce;
use App\Platform\History\History;
use App\Platform\History\HistoryEntry;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Votes;
use App\Platform\Settings\Settings;
use App\Platform\SignIn\SecondStep;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Crops;
use Modules\Farmers\Farmer;
use Modules\Farmers\Farmers;
use Modules\Farmers\Purpose;
use Modules\Messages\Message;
use Modules\Payments\Backs;
use Modules\Payments\CannotPay;
use Modules\Payments\CountMoney;
use Modules\Payments\ExamplePayer;
use Modules\Payments\Money;
use Modules\Payments\PayBack;
use Modules\Payments\Payer;
use Modules\Payments\Payment;
use Modules\Payments\PayWay;
use Modules\Payments\Price;
use Modules\Payments\Prices;
use Modules\Payments\Run;
use Modules\Payments\Runs;
use Modules\Payments\SendWard;
use Modules\Payments\Warnings;
use Modules\Payments\Ways;
use Modules\Payments\Wrong;
use Modules\Weighing\Scale;
use Modules\Weighing\Weighing;
use Modules\Weighing\Wrong as WrongWeight;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function (): void {
    $this->travelTo('2027-02-10 09:00');
    foreach (['crops', 'weighing', 'payments', 'messages'] as $module) {
        app(ModuleManager::class)->switch($module, true);
    }
    app(Settings::class)->put('messages.example', true);
    app(Settings::class)->put('payments.example', true);
    $this->at = places();
    $nation = Area::nation();
    $this->lerato = person('finance-manager', $nation, 'Lerato');
    $this->johan = person('payment-approver', $nation, 'Johan');
    $this->clerk = person('weighing-clerk', $this->at['ward'], 'Busi');
    $this->checker = person('quality-checker', $this->at['ward'], 'Themba');
    $this->sipho = person('field-officer', $this->at['ward'], 'Sipho');
    $this->naledi = person('ward-manager', $this->at['ward'], 'Naledi');
    app(Crops\StartContent::class)->add();
    Crops\Crop::query()->update(['published_at' => now()]);
    $this->spinach = 'crop:'.Crops\Crop::where('key', 'spinach')->value('id');
    $this->secret = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
    foreach ([$this->lerato, $this->johan] as $one) {
        app(SecondStep::class)->turnOn($one, $this->secret);
    }
    $this->prices = app(Prices::class);
    $this->ways = app(Ways::class);
    $this->runs = app(Runs::class);
    $this->price = function (int $a = 1200, int $b = 900, int $c = 500, string $from = '2027-01-01'): void {
        $this->prices->ask($this->lerato, $this->spinach, ['A' => $a, 'B' => $b, 'C' => $c], now()->parse($from));
        $this->prices->decide($this->johan, $this->spinach, true, null);
    };
    $this->farmer = function (string $name, string $phone, ?string $account = '62000000001'): Farmer {
        $farmer = app(Farmers::class)->add($this->sipho, $this->at['ward'], ['name' => $name, 'phone' => $phone, 'farms' => ['vegetables']]);
        if ($account !== null) {
            $this->ways->decide($this->naledi, $this->ways->ask($this->sipho, $farmer, ['kind' => 'bank', 'bank' => 'fnb', 'number' => $account, 'holder' => $name]), true, null);
        }

        return $farmer;
    };
    $this->weigh = function (Farmer $farmer, float $kg, ?string $grade = 'A', int $days = 1): Weighing {
        $slip = app(Scale::class)->weigh($this->clerk, $farmer, ['product' => $this->spinach, 'crates' => [$kg]], now()->subDays($days));
        $grade !== null && app(Scale::class)->grade($this->checker, $slip, $grade, $grade === 'refused' ? 'rotten' : null);

        return Weighing::numbered($slip->number);
    };
    $this->start = fn (string $how = 'service'): Run => $this->runs->start($this->lerato, $this->at['ward'], ['name' => 'First half', 'until' => '2027-02-10', 'how' => $how])->refresh();
    $this->code = fn (): string => moneyCode($this->secret);
    $this->go = function (Run $run): Run {
        $this->runs->ask($this->lerato, $run);
        $this->runs->agree($this->johan, $run->refresh(), ($this->code)());

        return $run->refresh();
    };
});

/** The clock of the codes is the real one. One before and one after are good too, so three in a row are never the same. */
function moneyCode(string $secret): string
{
    static $turn = 0;
    $codes = new Google2FA;

    return $codes->oathTotp($secret, $codes->getTimestamp() + ($turn++ % 3) - 1);
}

it('needs two people for a price, and never changes what was weighed before', function (): void {
    $this->prices->ask($this->lerato, $this->spinach, ['A' => 1200, 'B' => 900, 'C' => 500], now()->subDays(20));
    expect($this->prices->today())->toBe([])
        ->and(fn () => $this->prices->decide($this->lerato, $this->spinach, true, null))->toThrow(Wrong::class, 'You wrote this price');
    $this->prices->decide($this->johan, $this->spinach, true, null);
    expect(fn () => $this->prices->ask($this->lerato, $this->spinach, ['A' => 1, 'B' => 1, 'C' => 1], now()))->toThrow(Wrong::class, 'starts tomorrow')
        ->and(fn () => $this->prices->ask($this->lerato, $this->spinach, ['A' => 1, 'B' => 5, 'C' => 1], now()->addDay()))->toThrow(Wrong::class, 'better grade');
    ($this->price)(1500, 1000, 600, '2027-02-11');
    expect($this->prices->on($this->spinach, 'A', '2027-02-10'))->toBe(1200)->and($this->prices->on($this->spinach, 'A', '2027-02-11'))->toBe(1500)
        // The clerk sees the price of today beside the food.
        ->and(app(Produce::class)->find($this->spinach)['prices'])->toBe(['A' => 1200, 'B' => 900, 'C' => 500]);
    // Agreed too late: it starts on the day of the yes, and not in the past.
    $this->prices->ask($this->lerato, $this->spinach, ['A' => 1600, 'B' => 1000, 'C' => 600], now()->addDays(2));
    $this->travel(10)->days();
    $this->prices->decide($this->johan, $this->spinach, true, null);
    expect($this->prices->on($this->spinach, 'A', '2027-02-15'))->toBe(1500)->and($this->prices->on($this->spinach, 'A', '2027-02-20'))->toBe(1600);
});

it('pays each slip once, with the price of its day, and says why somebody is not in the list', function (): void {
    ($this->price)();
    ($this->price)(2000, 1000, 600, '2027-02-11');
    $thandi = ($this->farmer)('Thandi', '082 555 0001');
    $poor = ($this->farmer)('Nobody', '082 555 0002', null);
    $slip = ($this->weigh)($thandi, 10.55);
    ($this->weigh)($thandi, 4, 'B');
    ($this->weigh)($thandi, 9, 'refused');
    ($this->weigh)($thandi, 9, null);
    $asked = ($this->weigh)($thandi, 7);
    app(Scale::class)->ask($this->sipho, $asked, ['kind' => 'question', 'why' => 'Not right']);
    ($this->weigh)($poor, 5);

    $run = ($this->start)();
    $payment = Payment::sole();
    expect($run)->state->toBe('draft')->farmers->toBe(1)->net->toBe(12660 + 3600)->left_out->toEqual(['way' => 1, 'price' => 0, 'asked' => 1])
        ->and($payment)->gross->toBe(16260)->lines->toHaveCount(2)->last->toBe('0001')
        ->and(fn () => ($this->start)())->toThrow(Wrong::class, 'still open')
        // The weight cannot change under the money.
        ->and(fn () => app(Scale::class)->ask($this->sipho, $slip, ['kind' => 'weight', 'now' => 20, 'why' => 'More']))->toThrow(WrongWeight::class, 'money for this slip')
        ->and(fn () => DB::transaction(fn () => DB::table('paid_slips')->insert(['slip' => $slip->number, 'weighed_on' => $slip->weighed_on->toDateString(), 'payment' => 'P270210-AAAAA-AAAAA'])))->toThrow(UniqueConstraintViolationException::class);
    ($this->go)($run);
    expect($payment->refresh())->state->toBe('paid')->and($run->refresh()->state)->toBe('done');
    // Everybody is paid, so the next list has nobody.
    expect(($this->start)())->farmers->toBe(0);
});

it('never lets one person do both, and asks for the second step', function (): void {
    ($this->price)();
    ($this->weigh)(($this->farmer)('Thandi', '082 555 0001'), 10);
    $run = ($this->start)();
    $this->runs->ask($this->lerato, $run);
    $run->refresh();
    expect(fn () => $this->runs->agree($this->lerato, $run, ($this->code)()))->toThrow(Wrong::class, 'You prepared')
        ->and(fn () => $this->runs->agree($this->johan, $run, '000 000'))->toThrow(Wrong::class, 'not right');
    $this->actingAs($this->lerato)->post("/hq/money/runs/{$run->id}/agree", ['code' => '123456'])->assertForbidden();
    $this->actingAs($this->johan)->post('/hq/money/runs', [])->assertForbidden();
    $this->actingAs($this->johan)->post("/hq/money/runs/{$run->id}/back", ['why' => 'Bheki is missing'])->assertSessionHasNoErrors();
    expect($run->refresh())->state->toBe('draft')->why->toBe('Bheki is missing');
    $this->runs->ask($this->lerato, $run);
    $this->actingAs($this->johan)->post("/hq/money/runs/{$run->id}/agree", ['code' => ($this->code)()])->assertSessionHasNoErrors();
    expect($run->refresh()->state)->toBe('done')->and($run->agreed_by)->toBe('Johan');
});

it('does not let somebody agree to the own money', function (): void {
    ($this->price)();
    $own = ($this->farmer)('Johan too', '082 555 0009');
    $own->update(['user_id' => $this->johan->id]);
    ($this->weigh)($own, 10);
    $run = ($this->start)();
    $this->runs->ask($this->lerato, $run);
    expect(fn () => $this->runs->agree($this->johan, $run->refresh(), ($this->code)()))->toThrow(Wrong::class, 'yourself');
});

it('breaks the seal when somebody changes the list in the database', function (string $how): void {
    ($this->price)();
    $thandi = ($this->farmer)('Thandi', '082 555 0001');
    $thief = ($this->farmer)('Thief', '082 555 0666', '62000000666');
    ($this->weigh)($thandi, 10);
    $run = ($this->start)();
    $this->runs->ask($this->lerato, $run);
    match ($how) {
        'amount' => DB::table('payments')->update(['net' => 99999900]),
        'account' => DB::table('payments')->update(['way_id' => PayWay::where('farmer_id', $thief->id)->value('id')]),
        default => DB::table('pay_ways')->where('farmer_id', $thandi->id)->update(['hash' => str_repeat('a', 64)]),
    };
    expect(fn () => $this->runs->agree($this->johan, $run->refresh(), ($this->code)()))->toThrow(Wrong::class, 'changed');
    // And also between the yes and the money.
    Run::whereKey($run->id)->update(['state' => 'sending']);
    (new SendWard($run->id, $this->at['ward']->id))->handle($this->runs);
    expect($run->refresh()->state)->toBe('stopped')->and(Payment::where('state', 'paid')->exists())->toBeFalse()
        ->and(collect(app(Warnings::class)->find())->pluck('title')->join(' '))->toContain('was stopped');
})->with(['amount', 'account', 'details']);

it('does not pay to an account whose locked details were swapped', function (): void {
    ($this->price)();
    $thandi = ($this->farmer)('Thandi', '082 555 0001');
    $thief = ($this->farmer)('Thief', '082 555 0666', '62000000666');
    ($this->weigh)($thandi, 10);
    $run = ($this->start)();
    DB::table('pay_ways')->where('farmer_id', $thandi->id)->update(['details' => DB::table('pay_ways')->where('farmer_id', $thief->id)->value('details')]);
    ($this->go)($run);
    expect(Payment::sole())->state->toBe('failed')->why->toBe('stopped');
});

it('keeps bank details locked, and a change needs a person, some days and no "this was not me"', function (): void {
    $thandi = ($this->farmer)('Thandi', '082 555 0001');
    app(Farmers::class)->answer($this->sipho, $thandi, Purpose::Messages, true);
    $raw = DB::table('pay_ways')->sole();
    expect($raw->details)->not->toContain('62000000001')->and(HistoryEntry::query()->get()->toJson())->not->toContain('62000000001')
        ->and(json_encode(app(Money::class)->of([$thandi->id])))->not->toContain('62000000001')->toContain('0001');
    $new = $this->ways->ask($this->sipho, $thandi, ['kind' => 'cash', 'number' => '082 555 7777']);
    expect(fn () => $this->ways->decide($this->sipho, $new, true, null))->toThrow(Wrong::class, 'yourself');
    $this->ways->decide($this->naledi, $new, true, null);
    expect($this->ways->of($thandi->id)->last)->toBe('0001')->and($new->refresh()->from_on->toDateString())->toBe('2027-02-13')
        ->and(Message::where('about', "payway:{$new->id}")->value('people'))->toBe(1);
    $this->travel(4)->days();
    expect($this->ways->of($thandi->id)->last)->toBe('7777');
    $this->ways->stop($this->sipho, $new);
    expect($this->ways->of($thandi->id)->last)->toBe('0001')
        ->and(fn () => $this->ways->ask($this->sipho, $thandi, ['kind' => 'bank', 'bank' => 'fnb', 'number' => '12']))->toThrow(Wrong::class, '7 to 13');
});

it('shows the second person what to look at', function (): void {
    ($this->price)();
    foreach (['One', 'Two', 'Three'] as $n => $name) {
        ($this->weigh)(($this->farmer)($name, "082 555 010{$n}"), 10);
    }
    $rich = ($this->farmer)('Rich', '082 555 0105', null);
    $this->ways->decide($this->naledi, $this->ways->ask($this->sipho, $rich, ['kind' => 'cash', 'number' => '082 555 0105']), true, null);
    ($this->weigh)($rich, 500);
    ($this->start)();
    expect(Payment::where('farmer_id', $rich->id)->value('looks'))->toBe(['limit'])
        ->and(Payment::where('farmer_id', '!=', $rich->id)->get()->pluck('looks')->unique()->all())->toBe([['shared']]);
});

it('takes something off only after a yes, and gives it back when the payment goes away', function (): void {
    ($this->price)();
    $thandi = ($this->farmer)('Thandi', '082 555 0001');
    $backs = app(Backs::class);
    $feed = $backs->ask($this->lerato, $thandi, ['what' => 'Two bags of feed', 'rand' => 30, 'part' => 20]);
    ($this->weigh)($thandi, 10);
    $run = ($this->start)();
    expect(Payment::sole())->back->toBe(0)->net->toBe(12000);
    $this->runs->drop($this->lerato, $run);
    expect(Payment::count())->toBe(0)->and(DB::table('paid_slips')->count())->toBe(0);

    $backs->say($this->sipho, $feed, true, 'sign', 'M10 10L20 20');
    expect(fn () => $backs->ask($this->lerato, $thandi, ['what' => 'Seed', 'rand' => 30, 'part' => 50]))->toThrow(Wrong::class, 'At least half');
    $run = ($this->start)();
    $payment = Payment::sole();
    expect($payment)->back->toBe(2400)->net->toBe(9600)->and($feed->refresh()->left)->toBe(600);
    $this->runs->takeOut($this->lerato, $payment, 'She asked us to wait');
    expect($feed->refresh()->left)->toBe(3000)->and($run->refresh()->farmers)->toBe(0)->and(fn () => $this->runs->ask($this->lerato, $run))->toThrow(Wrong::class, 'nobody');
    $this->runs->drop($this->lerato, $run);
    ($this->weigh)($thandi, 10);
    ($this->go)(($this->start)());
    expect($feed->refresh())->left->toBe(0)->state->toBe('done')->and(Payment::sole()->back)->toBe(3000);
});

it('pays again after a payment came back, and never to the same wrong account', function (): void {
    ($this->price)();
    $thandi = ($this->farmer)('Thandi', '082 555 0001', '62000000099');
    ($this->weigh)($thandi, 10);
    ($this->go)(($this->start)());
    expect(Payment::sole())->state->toBe('failed')->why->toBe('account')->and($this->ways->of($thandi->id))->toBeNull()->and(($again = ($this->start)())->left_out['way'])->toBe(1);
    $this->runs->drop($this->lerato, $again);
    $this->ways->decide($this->naledi, $this->ways->ask($this->sipho, $thandi, ['kind' => 'shap', 'number' => '082 555 0001']), true, null);
    $run = ($this->start)();
    expect($run->payments()->sole()->looks)->toBe(['again']);
    ($this->go)($run);
    expect($run->payments()->sole())->state->toBe('paid')->net->toBe(12000);
});

it('does not pay twice when the line to the service breaks', function (): void {
    ($this->price)();
    ($this->weigh)(($this->farmer)('Thandi', '082 555 0001'), 10);
    $broken = new class extends ExamplePayer
    {
        public int $calls = 0;

        /** @var array<string, int> */
        public array $paid = [];

        public function pay(array $orders): array
        {
            foreach ($orders as $one) {
                // A real service knows our number and pays it once.
                $this->paid[$one['number']] ??= $one['cents'];
            }
            if (++$this->calls === 1) {
                throw new CannotPay('The line broke');
            }

            return parent::pay($orders);
        }
    };
    $runs = new class(app(History::class), app(Settings::class), app(SecondStep::class), app(Access::class), app(Votes::class)) extends Runs
    {
        public Payer $service;

        public function payer(): Payer
        {
            return $this->service;
        }
    };
    $runs->service = $broken;
    $run = ($this->start)();
    $this->runs->ask($this->lerato, $run);
    Run::whereKey($run->id)->update(['state' => 'sending']);
    expect(fn () => $runs->send($run->refresh(), $this->at['ward']->id))->toThrow(CannotPay::class)->and(Payment::sole()->state)->toBe('sent');
    $runs->send($run->refresh(), $this->at['ward']->id);
    expect(Payment::sole()->state)->toBe('paid')->and($broken->paid)->toHaveCount(1)->and($run->refresh()->state)->toBe('done');
});

it('makes a file for the bank only after the yes, with the second step', function (): void {
    ($this->price)();
    ($this->weigh)(($this->farmer)('=Thandi', '082 555 0001'), 10);
    $other = ($this->farmer)('Bheki', '082 555 0002', '62000000002');
    ($this->weigh)($other, 5);
    $run = ($this->start)('file');
    $this->actingAs($this->lerato)->post("/hq/money/runs/{$run->id}/file", ['code' => ($this->code)()])->assertSessionHasErrors('work');
    ($this->go)($run);
    expect($run->refresh()->state)->toBe('agreed')->and(Payment::where('state', 'ready')->count())->toBe(2);
    $this->actingAs($this->lerato)->post("/hq/money/runs/{$run->id}/file", ['code' => '111111'])->assertSessionHasErrors('work');
    $file = $this->actingAs($this->lerato)->post("/hq/money/runs/{$run->id}/file", ['code' => ($this->code)()])->assertOk()->streamedContent();
    expect($file)->toContain('250655,62000000001,Thandi,120.00')->not->toContain('=Thandi')->and(substr_count($file, "\n"))->toBe(3)->and($run->refresh()->state)->toBe('sending');
    $this->actingAs($this->lerato)->post('/hq/money/slips/'.Payment::where('farmer_id', $other->id)->value('number').'/fail', ['why' => 'name'])->assertSessionHasNoErrors();
    $this->actingAs($this->lerato)->post("/hq/money/runs/{$run->id}/arrived")->assertSessionHasNoErrors();
    expect($run->refresh()->state)->toBe('done')->and(Payment::pluck('state')->sort()->values()->all())->toBe(['failed', 'paid']);
});

it('never pays an example in production', function (): void {
    app()->detectEnvironment(fn () => 'production');
    expect($this->runs->payer())->toBeNull()->and(fn () => new ExamplePayer)->toThrow(LogicException::class);
});

it('shows a farmer her money, and nobody the money of another', function (): void {
    ($this->price)();
    $thandi = ($this->farmer)('Thandi', '082 555 0001');
    $me = person('farmer', $this->at['ward'], 'Thandi');
    $thandi->update(['user_id' => $me->id]);
    $other = ($this->farmer)('Bheki', '082 555 0002', '62000000002');
    ($this->weigh)($thandi, 10);
    ($this->weigh)($other, 10);
    ($this->go)(($this->start)());
    ($this->weigh)($thandi, 2);
    $this->actingAs($me)->get('/my/money')->assertInertia(fn (Page $page) => $page->component('money/Mine')->where('money.owed', 2400)->where('money.year', 12000)->has('money.payments', 1)->where('money.payments.0.state', 'paid')->where('prices.0.prices.A', 1200));
    $mine = Payment::where('farmer_id', $thandi->id)->sole();
    $this->actingAs($me)->post('/my/money/'.Payment::where('farmer_id', $other->id)->value('number').'/question')->assertNotFound();
    $this->actingAs($me)->post("/my/money/{$mine->number}/question")->assertSessionHasNoErrors();
    $this->actingAs($this->lerato)->get('/hq/money/questions')->assertInertia(fn (Page $page) => $page->has('questions', 1));
    $this->actingAs($this->lerato)->post("/hq/money/slips/{$mine->number}/answer", ['words' => 'The price was R 12.'])->assertSessionHasNoErrors();
    expect($mine->refresh()->answer)->toBe('The price was R 12.');
    $way = PayWay::where('farmer_id', $other->id)->sole();
    $this->actingAs($me)->post("/my/money/way/{$way->id}/stop")->assertNotFound();
    $this->actingAs($me)->get('/hq/money')->assertForbidden();
    // Who only weighs does not see what somebody earns.
    $this->actingAs($this->clerk)->get("/hq/farmers/{$thandi->id}/money")->assertForbidden();
    expect(app(FieldParts::class)->factsOf([$thandi->id], $this->clerk))->not->toHaveKey('money')->and(app(FieldParts::class)->factsOf([$thandi->id], $this->sipho))->toHaveKey('money');
    // The officer sees it on the page of the farmer, and the clerk does not change anything.
    $this->actingAs($this->sipho)->get("/hq/farmers/{$thandi->id}/money")->assertOk();
    $this->actingAs($this->clerk)->post("/hq/farmers/{$thandi->id}/money/way", [])->assertForbidden();
});

it('takes money work from a phone without network', function (): void {
    ($this->price)();
    $thandi = ($this->farmer)('Thandi', '082 555 0001', null);
    $send = fn (string $kind, array $data) => app(FieldParts::class)->do($kind, $this->sipho, ['farmer' => $thandi->id, ...$data], now());
    $id = (string) Str::uuid7();
    expect($send('pay.way', ['id' => $id, 'kind' => 'bank', 'bank' => 'capitec', 'number' => '1400000123', 'holder' => 'Thandi'])['status'])->toBe('done')
        ->and($send('pay.way', ['id' => $id, 'kind' => 'bank', 'bank' => 'capitec', 'number' => '1400000123', 'holder' => 'Thandi'])['status'])->toBe('refused')
        ->and($send('pay.way', ['id' => (string) Str::uuid7(), 'kind' => 'bank', 'number' => '1400000123'])['message'])->toBe('Choose the bank.');
    $back = app(Backs::class)->ask($this->lerato, $thandi, ['what' => 'Seed', 'rand' => 30, 'part' => 10]);
    expect($send('pay.say', ['back' => $back->id, 'yes' => true])['message'])->toBe('The farmer signs for a yes.')
        ->and($send('pay.say', ['back' => $back->id, 'yes' => true, 'sign' => 'M1 1L2 2'])['status'])->toBe('done')->and(PayBack::sole()->state)->toBe('agreed');
});

it('counts the money from a ward to the nation', function (): void {
    $thandi = ($this->farmer)('Thandi', '082 555 0001');
    ($this->weigh)($thandi, 10);
    CountMoney::count($this->at['ward']->id);
    expect(DB::table('ward_money')->sole())->owed->toBe(0)->no_price->toBe(1);
    ($this->price)();
    ($this->weigh)(($this->farmer)('Poor', '082 555 0002', null), 5, 'C', 20);
    CountMoney::count($this->at['ward']->id);
    $this->actingAs($this->lerato)->get('/hq/money/numbers')->assertInertia(fn (Page $page) => $page->where('sum.owed', 14500)->where('sum.farmers', 2)->where('sum.no_way', 1)->has('below', 1));
    expect(collect(app(Warnings::class)->find())->pluck('title')->join(' '))->toContain('wait longer than two weeks')
        ->and(app(Warnings::class)->ward($this->naledi, $this->at['ward']))->toHaveCount(1);
    $this->actingAs($this->naledi)->get('/hq/money/ways')->assertInertia(fn (Page $page) => $page->has('none', 1)->where('none.0.name', 'Poor'));
    $this->actingAs($this->naledi)->get('/hq/money/numbers?area='.Area::nation()->id)->assertNotFound();
});

it('keeps the price list and the pages in order', function (): void {
    ($this->price)();
    $this->actingAs($this->lerato)->get('/hq/money')->assertInertia(fn (Page $page) => $page->component('money/Index')->where('example', true));
    $this->actingAs($this->lerato)->post('/hq/money/prices', ['product' => $this->spinach, 'cents' => ['A' => 1300, 'B' => 900, 'C' => 500], 'from' => '2027-02-11'])->assertSessionHasNoErrors();
    expect(Price::where('state', 'asks')->count())->toBe(3);
    $this->actingAs($this->lerato)->post('/hq/money/prices/decide', ['product' => $this->spinach, 'yes' => true])->assertForbidden();
    $this->actingAs($this->johan)->post('/hq/money/prices/decide', ['product' => $this->spinach, 'yes' => true])->assertSessionHasNoErrors();
    $this->actingAs($this->johan)->get('/hq/money/prices')->assertInertia(fn (Page $page) => $page->where('products', fn ($all) => collect($all)->firstWhere('key', $this->spinach)['next']['from'] === '2027-02-11'));
    ($this->weigh)(($this->farmer)('Thandi', '082 555 0001'), 10);
    $run = ($this->start)();
    $this->actingAs($this->johan)->get("/hq/money/runs/{$run->id}")->assertInertia(fn (Page $page) => $page->has('payments', 1)->where('can.approve', true)->where('can.prepare', false));
    $this->actingAs($this->lerato)->get('/hq/money/slips/'.Payment::sole()->number)->assertOk();
});

it('takes a visit of today from a phone that is past midnight already', function (): void {
    app(ModuleManager::class)->switch('visits', true);
    $this->travelTo('2027-02-10 22:30');
    $thandi = ($this->farmer)('Thandi', '082 555 0001');
    $this->actingAs($this->sipho)->post("/hq/farmers/{$thandi->id}/visits", ['state' => 'good', 'about' => [], 'day' => '2027-02-11'])->assertSessionHasNoErrors();
    expect(DB::table('visits')->value('visited_on'))->toBe('2027-02-10');
});
