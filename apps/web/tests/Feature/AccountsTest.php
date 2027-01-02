<?php

use App\Platform\Field\FieldParts;
use App\Platform\Field\ProofParts;
use App\Platform\History\HistoryEntry;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use App\Platform\Settings\Settings;
use App\Platform\SignIn\SecondStep;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Budgets\Bank;
use Modules\Budgets\BankAccount;
use Modules\Budgets\BankFile;
use Modules\Budgets\Book;
use Modules\Budgets\Budgets;
use Modules\Budgets\Cost;
use Modules\Budgets\Costs;
use Modules\Budgets\Income;
use Modules\Budgets\Incomes;
use Modules\Budgets\Months;
use Modules\Budgets\Move;
use Modules\Budgets\Moves;
use Modules\Budgets\Statement;
use Modules\Budgets\Warnings;
use Modules\Budgets\Wrong;
use Modules\Crops;
use Modules\Farmers\Farmer;
use Modules\Farmers\Farmers;
use Modules\Payments\Payment;
use Modules\Payments\Prices;
use Modules\Payments\Run;
use Modules\Payments\Runs;
use Modules\Payments\Ways;
use Modules\Weighing\Scale;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function (): void {
    $this->travelTo('2027-02-10 09:00');
    Storage::fake();
    foreach (['crops', 'weighing', 'payments', 'budgets'] as $module) {
        app(ModuleManager::class)->switch($module, true);
    }
    app(Settings::class)->put('payments.example', true);
    $this->at = places();
    $nation = Area::nation();
    $this->lerato = person('finance-manager', $nation, 'Lerato');
    $this->johan = person('payment-approver', $nation, 'Johan');
    $this->sipho = person('field-officer', $this->at['ward'], 'Sipho');
    $this->naledi = person('ward-manager', $this->at['ward'], 'Naledi');
    $this->themba = person('regional-manager', $this->at['region'], 'Themba');
    $this->sello = person('driver', $this->at['region'], 'Sello');
    foreach ([$this->lerato, $this->johan] as $one) {
        app(SecondStep::class)->turnOn($one, 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');
    }
    $this->costs = app(Costs::class);
    $this->bank = app(Bank::class);
    $this->book = app(Book::class);
    $this->code = function (): string {
        static $turn = 0;
        $codes = new Google2FA;

        return $codes->oathTotp('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', $codes->getTimestamp() + ($turn++ % 3) - 1);
    };
    $this->cost = fn ($by, int $cents, array $more = [], ?string $photo = 'costs/x.jpg'): Cost => $this->costs->write($by, $this->at['ward'], ['kind' => 'fuel', 'what' => 'Diesel', 'cents' => $cents, 'day' => '2027-02-10', 'paid' => 'company', ...$more], $photo)->refresh();
    $this->account = fn (string $pot, string $number): BankAccount => $this->bank->addAccount($this->lerato, ['name' => ucfirst($pot), 'pot' => $pot, 'number' => $number]);
    $this->bring = fn (BankAccount $account, string $text, string $name = 'feb.csv'): BankFile => $this->bank->bring($this->lerato, $account, UploadedFile::fake()->createWithContent($name, $text))->refresh();
    $this->line = fn (int $cents): object => DB::table('bank_lines')->where('cents', $cents)->sole();
    /** A list for two farmers that goes with a file. */
    $this->list = function (string $how = 'file'): Run {
        app(Crops\StartContent::class)->add();
        Crops\Crop::query()->update(['published_at' => now()]);
        $spinach = 'crop:'.Crops\Crop::where('key', 'spinach')->value('id');
        app(Prices::class)->ask($this->lerato, $spinach, ['A' => 1200, 'B' => 900, 'C' => 500], now()->subDays(30));
        app(Prices::class)->decide($this->johan, $spinach, true, null);
        $clerk = person('weighing-clerk', $this->at['ward'], 'Busi');
        $checker = person('quality-checker', $this->at['ward'], 'Themba');
        foreach (['Thandi' => 10, 'Bheki' => 20] as $name => $kg) {
            $farmer = app(Farmers::class)->add($this->sipho, $this->at['ward'], ['name' => $name, 'phone' => '082 555 00'.$kg, 'farms' => ['vegetables']]);
            app(Ways::class)->decide($this->naledi, app(Ways::class)->ask($this->sipho, $farmer, ['kind' => 'bank', 'bank' => 'fnb', 'number' => "62000000{$kg}", 'holder' => $name]), true, null);
            app(Scale::class)->grade($checker, app(Scale::class)->weigh($clerk, $farmer, ['product' => $spinach, 'crates' => [$kg]], now()->subDay()), 'A', null);
        }
        $run = app(Runs::class)->start($this->lerato, $this->at['ward'], ['name' => 'First half', 'until' => '2027-02-10', 'how' => $how])->refresh();
        app(Runs::class)->ask($this->lerato, $run);
        app(Runs::class)->agree($this->johan, $run->refresh(), ($this->code)());
        if ($how === 'file') {
            iterator_to_array(app(Runs::class)->file($this->lerato, $run->refresh(), ($this->code)()), false);
        }

        return $run->refresh();
    };
    $this->numbers = fn (): array => [Payment::where('net', 12000)->value('number'), Payment::where('net', 24000)->value('number')];
});

function linesOf(string $text): array
{
    $path = tempnam(sys_get_temp_dir(), 'bank');
    file_put_contents($path, $text);
    $read = Statement::open($path);
    $lines = iterator_to_array($read->lines(), false);
    unlink($path);

    return [$lines, $read];
}

it('reads what banks give, in three kinds of files', function (): void {
    [$lines, $file] = linesOf("ACCOUNT TRANSACTION HISTORY\n\nName:, Mr A Farmer\nAccount:, 62000001234, [Business]\nBalance:, 1000.00\n\nDate, Amount, Balance, Description\n2027/02/01, -120.00, 880.00, P270201-ABCDE-FGHJK\n2027/02/02, 1000.50, 1880.50, \"DEPOSIT, CASH\"\n");
    expect($lines)->toBe([['day' => '2027-02-01', 'cents' => -12000, 'text' => 'P270201-ABCDE-FGHJK'], ['day' => '2027-02-02', 'cents' => 100050, 'text' => 'DEPOSIT, CASH']])->and($file->account)->toBe('62000001234')->and($file->opening)->toBe(100000)->and($file->closing)->toBe(188050);

    // A table with two columns, points between the days, commas in the cents, and the newest line first.
    [$lines, $file] = linesOf("Transaction Date;Description;Money Out;Money In;Balance\n05/02/2027;Fee;7,50;;R 1 992,50\n04/02/2027;Sale;;\"R 2 000,00\";R 2 000,00\n");
    expect(array_column($lines, 'cents'))->toBe([-750, 200000])->and($file->opening)->toBe(0)->and($file->closing)->toBe(199250);

    [$lines, $file] = linesOf("OFXHEADER:100\nDATA:OFXSGML\n\n<OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS><BANKACCTFROM><BANKID>250655<ACCTID>62000001234<ACCTTYPE>CHECKING</BANKACCTFROM><BANKTRANLIST>\n<STMTTRN><TRNTYPE>DEBIT<DTPOSTED>20270203120000<TRNAMT>-99.95<FITID>1<NAME>Garage &amp; shop<MEMO>Diesel</STMTTRN>\n<STMTTRN>\n<TRNTYPE>CREDIT\n<DTPOSTED>20270204\n<TRNAMT>50\n<FITID>2\n<NAME>Back\n</STMTTRN></BANKTRANLIST><LEDGERBAL><BALAMT>12.30<DTASOF>20270204</LEDGERBAL><AVAILBAL><BALAMT>9999</AVAILBAL></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>");
    expect($lines)->toBe([['day' => '2027-02-03', 'cents' => -9995, 'text' => 'Garage & shop Diesel'], ['day' => '2027-02-04', 'cents' => 5000, 'text' => 'Back']])->and($file->account)->toBe('62000001234')->and($file->closing)->toBe(1230);

    [$lines, $file] = linesOf(":20:STATEMENT\n:25:250655/62000001234\n:28C:1/1\n:60F:C270201ZAR1000,00\n:61:2702010201D120,00NTRFP270201ABCDEFGHJK//1\n:86:Payment to\nfarmer\n:61:270202C50,5NMSCNONREF\n:86:Back\n:62F:C270202ZAR930,50\n-\n");
    expect($lines)->toBe([['day' => '2027-02-01', 'cents' => -12000, 'text' => 'P270201ABCDEFGHJK Payment tofarmer'], ['day' => '2027-02-02', 'cents' => 5050, 'text' => 'NONREF Back']])->and($file->opening)->toBe(100000)->and($file->closing)->toBe(93050)
        ->and(Bank::number($lines[0]['text']))->toBe('P270201-ABCDE-FGHJK');

    expect(fn () => linesOf('%PDF-1.7'))->toThrow(Wrong::class, 'PDF')->and(fn () => linesOf("a,b\n1,2\n"))->toThrow(Wrong::class, 'columns')->and(fn () => linesOf("Date,Amount\n31/02/2027,5\n"))->toThrow(Wrong::class, 'date');
});

it('knows the payments in a statement by our number, and shows only what does not fit', function (): void {
    $run = ($this->list)();
    [$one, $two] = ($this->numbers)();
    $account = ($this->account)('farmers', '62000001234');
    $file = ($this->bring)($account, "Date,Description,Amount\n2027-02-10,{$one},-120.00\n2027-02-10,".str_replace('-', '', $two).",-240.00\n2027-02-10,Monthly fee,-85.00\n");
    expect($file)->state->toBe('done')->lines->toBe(3)->fitted->toBe(2)->path->toBeNull()
        ->and($run->refresh()->state)->toBe('done')->and(Payment::where('state', 'paid')->whereNotNull('banked_on')->count())->toBe(2)
        ->and(Storage::allFiles('statements'))->toBe([]);
    // The same money in the book: nothing is owed any more.
    expect($this->book->balances())->toMatchArray(['farmers.food' => 36000, 'farmers.owed' => 0, 'farmers.bank' => -36000]);

    // The same file twice is refused, and a longer one brings only what is new.
    expect(fn () => ($this->bring)($account, "Date,Description,Amount\n2027-02-10,{$one},-120.00\n2027-02-10,".str_replace('-', '', $two).",-240.00\n2027-02-10,Monthly fee,-85.00\n"))->toThrow(Wrong::class, 'before');
    $more = ($this->bring)($account, "Date,Description,Amount\n2027-02-10,{$one},-120.00\n2027-02-10,{$one} again,-120.00\n2027-02-10,Monthly fee,-85.00\n");
    expect($more)->new->toBe(1)->and(DB::table('bank_lines')->where('why', 'twice')->count())->toBe(1)
        ->and(collect(app(Warnings::class)->find())->pluck('title')->join(' '))->toContain('paid one farmer twice');

    // A fee never stays in the money of farmers.
    $this->bank->fee($this->lerato, ($this->line)(-8500)->id);
    expect($this->book->balances()['farmers.putback'])->toBe(8500)->and(collect(app(Warnings::class)->find())->pluck('text')->join(' '))->toContain('Put R 85,00 back');
    ($this->bring)($account, "Date,Description,Amount\n2027-02-10,From us,85.00\n");
    $this->bank->putBack($this->lerato, ($this->line)(8500)->id);
    expect($this->book->balances()['farmers.putback'])->toBe(0);

    // The whole way of a payment, from the scale to the bank, is right.
    $paid = Payment::where('state', 'paid')->firstOrFail();
    $trail = app(ProofParts::class)->find('payment')->trail($paid->number);
    expect(collect($trail['checks'])->where('ok', false)->pluck('words')->all())->toBe([])->and(array_column($trail['steps'], 'who'))->toContain('Busi', 'Themba', 'Lerato', 'Johan');
    DB::table('prices')->where('grade', $paid->lines[0]['grade'])->update(['cents' => 1]);
    expect(collect(app(ProofParts::class)->find('payment')->trail($paid->number)['checks'])->where('ok', false)->pluck('words')->all())->toBe(['A price is not the agreed price of that day.']);
});

it('hears from the bank that a payment came back, and pays it again later', function (): void {
    $run = ($this->list)();
    [$one, $two] = ($this->numbers)();
    $account = ($this->account)('farmers', '1234');
    ($this->bring)($account, "Date,Description,Amount\n2027-02-10,{$one},-120.00\n2027-02-10,{$two},-240.00\n");
    ($this->bring)($account, "Date,Description,Amount\n2027-02-10,RETURNED {$two},240.00\n");
    expect(Payment::where('number', $two)->value('state'))->toBe('failed')->and($this->book->balances())->toMatchArray(['farmers.food' => 12000, 'farmers.owed' => 0, 'farmers.bank' => -12000])
        ->and(app(Runs::class)->start($this->lerato, $this->at['ward'], ['name' => 'Again', 'until' => '2027-02-10', 'how' => 'file'])->refresh()->farmers)->toBe(1);
});

it('refuses a file of another account, with a hole, or that does not add up', function (): void {
    $account = ($this->account)('costs', '62000001234');
    expect(($this->bring)($account, "Account: 62000009999\nDate,Description,Amount\n2027-02-01,x,-1.00\n")->message)->toContain('another account')
        ->and(($this->bring)($account, ":25:1234\n:60F:C270201ZAR100,00\n:61:270201D10,00NTRFX\n:62F:C270201ZAR50,00\n")->message)->toContain('do not add up')
        ->and(DB::table('bank_lines')->count())->toBe(0);
    ($this->bring)($account, "Date,Description,Amount,Balance\n2027-02-01,x,-1.00,99.00\n");
    expect($this->book->balances())->toMatchArray(['costs.bank' => 10000, 'costs.start' => -10000]);
    expect(($this->bring)($account, "Date,Description,Amount,Balance\n2027-02-05,y,-1.00,80.00\n")->gap)->toBeTrue();
    expect(fn () => ($this->account)('costs', '5678'))->toThrow(Wrong::class, 'already');
});

it('lets small costs with a photo go, and asks a second person for the rest', function (): void {
    expect(($this->cost)($this->sello, 30000))->state->toBe('agreed')->agreed_by->toBeNull()
        // Many small ones on one day are not small.
        ->and(($this->cost)($this->sello, 30000)->state)->toBe('asks')
        ->and(($this->cost)($this->sipho, 30000, photo: null)->state)->toBe('asks')
        ->and($this->book->balances())->toBe(['costs.owed' => -30000, 'costs.spent' => 30000]);
    $cost = ($this->cost)($this->naledi, 200000);
    expect(fn () => $this->costs->decide($this->naledi, $cost, true, null))->toThrow(Wrong::class, 'yourself');
    $this->actingAs($this->themba)->post("/hq/costs/{$cost->id}/decide", ['yes' => true])->assertSessionHasNoErrors();
    expect($cost->refresh())->state->toBe('agreed')->agreed_by->toBe('Themba');
    $big = ($this->cost)($this->sello, 1500000);
    $this->actingAs($this->themba)->post("/hq/costs/{$big->id}/decide", ['yes' => true])->assertSessionHasErrors('work');
    $this->actingAs($this->johan)->post("/hq/costs/{$big->id}/decide", ['yes' => false])->assertSessionHasErrors('why');
    $this->actingAs($this->johan)->post("/hq/costs/{$big->id}/decide", ['yes' => true])->assertSessionHasNoErrors();
    // A mistake is put right with a second line, and never taken out.
    $this->costs->takeBack($this->lerato, $big->refresh(), 'Written twice');
    expect($this->book->balances()['costs.spent'])->toBe(230000)->and(DB::table('bookings')->count())->toBe(4);
});

it('shows a cost only to who wrote it and who decides', function (): void {
    Storage::put('costs/x.jpg', 'photo');
    $cost = ($this->cost)($this->sello, 90000);
    $this->actingAs($this->sello)->get("/hq/costs/{$cost->id}/photo")->assertOk();
    $this->actingAs($this->sipho)->get("/hq/costs/{$cost->id}/photo")->assertNotFound();
    $far = person('regional-manager', $this->at['otherRegion'], 'Far');
    $this->actingAs($far)->get('/hq/costs')->assertInertia(fn (Page $page) => $page->has('asks', 0)->has('costs', 0));
    $this->actingAs($far)->post("/hq/costs/{$cost->id}/decide", ['yes' => true])->assertSessionHasErrors('work');
    $this->actingAs($this->themba)->get('/hq/costs')->assertInertia(fn (Page $page) => $page->component('accounts/Costs')->has('asks', 1)->where('asks.0.mine', false));
    $this->actingAs($this->sello)->post('/hq/costs', ['kind' => 'fuel', 'what' => 'x', 'cents' => 5, 'day' => '2027-02-10', 'area' => $this->at['farWard']->id, 'paid' => 'own'])->assertNotFound();
    $this->actingAs(person('weighing-clerk', $this->at['ward']))->get('/hq/costs')->assertForbidden();
    $this->actingAs($this->sello)->get('/hq/accounts')->assertForbidden();
});

it('takes a cost from a phone, and the photo that comes later', function (): void {
    $id = (string) Str::uuid7();
    $parts = app(FieldParts::class);
    $send = fn () => $parts->do('cost.add', $this->sello, ['id' => $id, 'kind' => 'fuel', 'what' => 'Diesel', 'cents' => 40000, 'day' => '2027-02-10', 'area' => $this->at['region']->id, 'paid' => 'own'], now());
    expect($send()['status'])->toBe('done')->and($send()['message'])->toBe('This was sent before.')->and(Cost::sole()->state)->toBe('asks')
        ->and($parts->photoFor($this->sipho, 'cost', $id))->toBeNull();
    $parts->photoFor($this->sello, 'cost', $id)('costs/new.jpg');
    expect(Cost::sole())->state->toBe('agreed')->photo_path->toBe('costs/new.jpg')
        ->and($parts->newsFor($this->sello, [])['costs']['value']['mine'])->toHaveCount(1)->and($parts->newsFor(person('weighing-clerk', $this->at['ward']), [])['costs']['value'])->toBeNull();
});

it('warns before a budget is used up, and then a second person looks at every cost', function (): void {
    $budgets = app(Budgets::class);
    $season = Budgets::seasons()[0];
    expect($season['from'])->toBe('2026-10-01')->and($season['to'])->toBe('2027-03-31');
    $ask = $budgets->ask($this->lerato, $this->at['region'], '', $season['key'], 100000);
    expect(fn () => $budgets->decide($this->lerato, $ask, true, null))->toThrow(Wrong::class, 'Another person')->and($budgets->left($this->at['ward']->path, 'fuel', now()))->toBeNull();
    $budgets->decide($this->johan, $ask, true, null);
    $fuel = $budgets->ask($this->lerato, $this->at['ward'], 'fuel', $season['key'], 45000);
    $budgets->decide($this->johan, $fuel, true, null);
    expect($budgets->left($this->at['ward']->path, 'fuel', now()))->toBe(['left' => 45000, 'area' => 'Ward 12', 'kind' => 'fuel'])->and($budgets->left($this->at['ward']->path, 'feed', now())['left'])->toBe(100000);
    ($this->cost)($this->sello, 40000);
    expect(($this->cost)($this->sipho, 20000)->state)->toBe('asks')->and(collect(app(Warnings::class)->find())->pluck('title')->join(' '))->toContain('budget for fuel of Ward 12 is nearly used up');
    $this->actingAs($this->themba)->get('/hq/budgets')->assertInertia(fn (Page $page) => $page->component('accounts/Budgets')->where('budgets.0.used', 40000)->has('below', 2)->where('below.0.used', 40000));
    $this->actingAs($this->themba)->get('/hq/budgets?area='.$this->at['otherRegion']->id)->assertNotFound();
    $this->actingAs($this->themba)->post('/hq/budgets', [])->assertForbidden();
    // A new number for the same season takes the place of the old one.
    $budgets->decide($this->johan, $budgets->ask($this->lerato, $this->at['ward'], 'fuel', $season['key'], 90000), true, null);
    expect($budgets->left($this->at['ward']->path, 'fuel', now())['left'])->toBe(50000);
});

it('matches costs, income and moves with the bank, when a person says so', function (): void {
    $account = ($this->account)('costs', '1111');
    $cost = ($this->cost)($this->sello, 30000);
    ($this->bring)($account, "Date,Description,Amount\n2027-02-10,ENGEN 123,-300.00\n2027-02-10,ENGEN 124,-301.00\n");
    $this->actingAs($this->lerato)->get('/hq/accounts/bank')->assertInertia(fn (Page $page) => $page->has('lines', 2)->where('lines', fn ($all) => collect($all)->firstWhere('cents', -30000)['ideas'][0]['id'] === $cost->id && collect($all)->firstWhere('cents', -30100)['ideas'] === []));
    $line = ($this->line)(-30000)->id;
    expect(fn () => $this->bank->match($this->lerato, ($this->line)(-30100)->id, 'cost', $cost->id))->toThrow(Wrong::class, 'does not fit');
    $this->actingAs($this->lerato)->post("/hq/accounts/lines/{$line}/match", ['about' => 'cost', 'id' => $cost->id])->assertSessionHasNoErrors();
    expect($cost->refresh()->banked_on->toDateString())->toBe('2027-02-10')->and($this->book->balances())->toMatchArray(['costs.owed' => 0, 'costs.bank' => -30000]);
    $this->bank->loosen($this->lerato, $line);
    expect($cost->refresh()->banked_on)->toBeNull()->and($this->book->balances())->toMatchArray(['costs.owed' => -30000, 'costs.bank' => 0]);

    $income = ($this->account)('income', '2222');
    $sale = app(Incomes::class)->write($this->lerato, $this->at['region'], ['kind' => 'sale', 'who' => 'Fresh Corner', 'what' => 'Spinach', 'cents' => 500000, 'day' => '2027-02-09']);
    ($this->bring)($income, "Date,Description,Amount\n2027-02-10,{$sale->number},5000.00\n2027-02-10,UNKNOWN,70.00\n");
    expect($sale->refresh()->state)->toBe('paid');
    $this->bank->income($this->lerato, ($this->line)(7000)->id, ['kind' => 'other', 'who' => 'Somebody', 'what' => 'Old crates']);
    expect(Income::count())->toBe(2)->and($this->book->balances())->toMatchArray(['income.bank' => 507000, 'income.sales' => -507000, 'income.due' => 0]);

    $moves = app(Moves::class);
    expect(fn () => $moves->ask($this->lerato, ['from' => 'farmers', 'to' => 'costs', 'cents' => 5, 'reason' => 'We need it']))->toThrow(Wrong::class, 'stays farmer money');
    $move = $moves->ask($this->lerato, ['from' => 'income', 'to' => 'costs', 'cents' => 100000, 'reason' => 'Money for February']);
    expect(fn () => $moves->decide($this->lerato, $move, true, ($this->code)(), null))->toThrow(Wrong::class, 'Another person')->and(fn () => $moves->decide($this->johan, $move, true, '1', null))->toThrow(Wrong::class, 'not right');
    $moves->decide($this->johan, $move, true, ($this->code)(), null);
    ($this->bring)($income, "Date,Description,Amount\n2027-02-10,OUT,-1000.00\n");
    ($this->bring)($account, "Date,Description,Amount\n2027-02-10,IN,1000.00\n");
    $this->bank->match($this->lerato, ($this->line)(-100000)->id, 'move', $move->id);
    $this->bank->match($this->lerato, ($this->line)(100000)->id, 'move', $move->id);
    expect($this->book->balances())->toMatchArray(['income.bank' => 407000, 'costs.bank' => 100000])->and(array_sum($this->book->balances()))->toBe(0)->and(Move::sole()->in_on)->not->toBeNull();
});

it('never mixes two pots and never changes a booking, not even in the database', function (): void {
    ($this->cost)($this->sello, 30000);
    $row = (array) DB::table('bookings')->first();
    $try = fn (Closure $do) => fn () => DB::transaction($do);
    expect($try(fn () => DB::table('bookings')->insert([...$row, 'id' => (string) Str::uuid7(), 'credit' => 'farmers.bank'])))->toThrow(QueryException::class, 'one_pot')
        ->and($try(fn () => DB::table('bookings')->update(['cents' => 1])))->toThrow(QueryException::class, 'never changes')
        ->and($try(fn () => DB::table('bookings')->delete()))->toThrow(QueryException::class, 'never changes');
});

it('closes a month with two people, and then nothing in it moves', function (): void {
    $months = app(Months::class);
    $january = now()->parse('2027-01-01');
    ($this->cost)($this->sello, 30000, ['day' => '2027-01-20']);
    $open = ($this->cost)($this->sipho, 80000, ['day' => '2027-01-21']);
    expect(fn () => $months->ask($this->lerato, $january))->toThrow(Wrong::class, 'costs still wait')->and(fn () => $months->ask($this->lerato, now()))->toThrow(Wrong::class, 'not over');
    $this->costs->decide($this->themba, $open, true, null);
    $this->actingAs($this->lerato)->post('/hq/accounts/months', ['month' => '2027-01-01'])->assertSessionHasNoErrors();
    $this->actingAs($this->lerato)->post('/hq/accounts/months/decide', ['month' => '2027-01-01', 'yes' => true])->assertForbidden();
    $this->actingAs($this->johan)->post('/hq/accounts/months/decide', ['month' => '2027-01-01', 'yes' => true])->assertSessionHasNoErrors();
    // What comes late stands in the month of today.
    ($this->cost)($this->sello, 10000, ['day' => '2027-01-25']);
    expect(DB::table('book_sums')->where('month', '2027-01-01')->where('account', 'costs.spent')->sum('cents'))->toEqual(110000)->and(DB::table('book_sums')->where('month', '2027-02-01')->where('account', 'costs.spent')->sum('cents'))->toEqual(10000)
        ->and(fn () => DB::transaction(fn () => DB::table('bookings')->insert([...(array) DB::table('bookings')->where('day', '2027-01-20')->first(), 'id' => (string) Str::uuid7()])))->toThrow(QueryException::class, 'closed');
    $csv = $this->actingAs($this->johan)->get('/hq/accounts/export?month=2027-01-01')->assertOk()->streamedContent();
    expect(substr_count($csv, "\n"))->toBe(5)->and($csv)->toContain('"Running costs",300.00,,fuel');
});

it('keeps the sums of the book true for a payment list with the example service', function (): void {
    ($this->list)('service');
    expect($this->book->balances())->toMatchArray(['farmers.food' => 36000, 'farmers.owed' => 0, 'farmers.bank' => -36000]);
    $sums = DB::table('book_sums')->where('account', 'farmers.food')->sole();
    expect($sums->area_id)->toBe($this->at['ward']->id)->and($sums->kind)->toBe('food');
    $this->actingAs($this->lerato)->get('/hq/accounts')->assertInertia(fn (Page $page) => $page->component('accounts/Pots')->where('pots.0.bank', -36000));
    foreach (['/hq/accounts/income', '/hq/accounts/months', '/hq/accounts/report', '/hq/budgets', '/hq/costs'] as $page) {
        $this->actingAs($this->johan)->get($page)->assertOk();
    }
    $this->actingAs($this->themba)->get('/hq/accounts/report')->assertInertia(fn (Page $page) => $page->where('months.5.food', 36000)->has('below', 1));
    expect(Farmer::count())->toBe(2)->and(HistoryEntry::where('action', 'pay-run.agreed')->count())->toBe(1);
});
