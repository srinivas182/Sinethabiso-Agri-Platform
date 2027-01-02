<?php

use App\Models\User;
use App\Platform\Field\FieldParts;
use App\Platform\Field\ProofParts;
use App\Platform\Field\Refused;
use App\Platform\Field\YesParts;
use App\Platform\History\History;
use App\Platform\History\HistoryEntry;
use App\Platform\History\SealHistory;
use App\Platform\History\Seals;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Roles;
use App\Platform\People\StandIn;
use App\Platform\Settings\Settings;
use App\Platform\SignIn\SecondStep;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Alerts\FindAlerts;
use Modules\Approvals\Audit;
use Modules\Approvals\FindOdd;
use Modules\Approvals\Point;
use Modules\Approvals\RuleChange;
use Modules\Approvals\Rules;
use Modules\Approvals\StandIns;
use Modules\Approvals\Wrong;
use Modules\Budgets\Cost;
use Modules\Budgets\Costs;
use Modules\Budgets\Moves;
use Modules\Budgets\Wrong as MoneyWrong;
use Modules\Farmers\Farmers;
use Modules\Payments\Ways;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function (): void {
    $this->travelTo('2027-02-10 09:00');
    Storage::fake();
    foreach (['crops', 'weighing', 'payments', 'budgets', 'alerts', 'approvals'] as $module) {
        app(ModuleManager::class)->switch($module, true);
    }
    $this->at = places();
    $nation = Area::nation();
    $this->lerato = person('finance-manager', $nation, 'Lerato');
    $this->johan = person('payment-approver', $nation, 'Johan');
    $this->mary = person('payment-approver', $nation, 'Mary');
    $this->palesa = person('programme-administrator', $nation, 'Palesa');
    $this->nomsa = person('internal-auditor', $nation, 'Nomsa');
    $this->sipho = person('field-officer', $this->at['ward'], 'Sipho');
    $this->naledi = person('ward-manager', $this->at['ward'], 'Naledi');
    $this->bongani = person('ward-manager', $this->at['otherWard'], 'Bongani');
    $this->themba = person('regional-manager', $this->at['region'], 'Themba');
    $this->ceo = person('group-ceo', $nation, 'Busisiwe');
    foreach ([$this->lerato, $this->johan, $this->mary, $this->palesa, $this->nomsa, $this->ceo] as $one) {
        app(SecondStep::class)->turnOn($one, 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');
    }
    $this->costs = app(Costs::class);
    $this->cost = fn (User $by, int $cents, array $more = [], ?string $photo = null, ?Area $area = null): Cost => $this->costs->write($by, $area ?? $this->at['ward'], ['kind' => 'fuel', 'what' => 'Diesel', 'cents' => $cents, 'day' => '2027-02-10', 'paid' => 'company', ...$more], $photo)->refresh();
    /** What waits for a person, as "kind title". */
    $this->waits = function (User $who): array {
        app(Access::class)->forget($who);
        $all = [];
        foreach (app(YesParts::class)->on() as $kind => $one) {
            $rows = $one->waiting($who, 20);
            expect($one->count($who))->toBe(count($rows));
            foreach ($rows as $row) {
                $all[] = "{$kind} {$row['title']}";
            }
        }

        return $all;
    };
    $this->forget = function (): void {
        foreach (User::all() as $one) {
            app(Access::class)->forget($one);
        }
        Cache::flush();
    };
    $this->codes = new class
    {
        private int $turn = 0;

        public function next(): string
        {
            $codes = new Google2FA;

            return $codes->oathTotp('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', $codes->getTimestamp() + ($this->turn++ % 3) - 1);
        }
    };
});

it('shows each thing to the nearest person who did not ask for it', function (): void {
    ($this->cost)($this->sipho, 60000);
    ($this->cost)($this->naledi, 70000, ['what' => 'Crates']);
    expect(($this->waits)($this->naledi))->toBe(['cost Diesel'])
        // Her own goes to the next person above.
        ->and(($this->waits)($this->themba))->toBe(['cost Crates'])
        ->and(($this->waits)($this->bongani))->toBe([])->and(($this->waits)($this->sipho))->toBe([])->and(($this->waits)($this->johan))->toBe([])
        ->and(($this->waits)($this->nomsa))->toBe([]);

    // After two days the level above sees it too.
    $this->travel(49)->hours();
    expect(($this->waits)($this->themba))->toBe(['cost Diesel', 'cost Crates'])->and(($this->waits)($this->naledi))->toBe(['cost Diesel']);

    // Where nobody leads the ward, it goes up at once.
    ($this->cost)(person('field-officer', $this->at['farWard'], 'Vusi'), 60000, ['what' => 'Far away'], null, $this->at['farWard']);
    $province = person('provincial-manager', $this->at['province'], 'Nandi');
    expect(($this->waits)($province))->toBe(['cost Crates', 'cost Far away']);
});

it('decides on one page by the rules of each module', function (): void {
    $cost = ($this->cost)($this->sipho, 60000);
    $this->actingAs($this->naledi)->get('/hq/yes')->assertOk()->assertInertia(fn (Page $page) => $page->component('approvals/Yes')->has('items', 1)->where('items.0.kind', 'cost')->where('items.0.warn', 'There is no photo of a receipt.')->where('counts.cost', 1)->where('yes', 1));
    // Somebody else with the address cannot do more than the module lets them.
    $this->actingAs($this->bongani)->post("/hq/yes/cost/{$cost->id}", ['yes' => true])->assertSessionHasErrors('work');
    $this->actingAs($this->sipho)->post("/hq/yes/cost/{$cost->id}", ['yes' => true])->assertSessionHasErrors('work');
    $this->actingAs($this->naledi)->post("/hq/yes/cost/{$cost->id}", ['yes' => false])->assertSessionHasErrors('why');
    $this->post("/hq/yes/cost/{$cost->id}", ['yes' => true])->assertSessionHasNoErrors()->assertSessionHas('notice', 'Agreed');
    $this->get('/hq/yes')->assertInertia(fn (Page $page) => $page->has('items', 0)->where('yes', 0)->has('done', 1)->where('done.0.action', 'cost.agreed'));
    $this->post('/hq/yes/nothing/'.$cost->id, ['yes' => true])->assertNotFound();
    $this->post('/hq/yes/cost/'.Str::uuid(), ['yes' => true])->assertSessionHasErrors('work');
});

it('lets somebody stand in, and only with the right to decide', function (): void {
    ($this->cost)($this->sipho, 60000);
    $stand = app(StandIns::class);
    expect(array_column($stand->candidates($this->naledi), 'name'))->toBe(['Bongani', 'Themba']);
    $this->actingAs($this->naledi)->post('/hq/yes/away', ['person' => $this->bongani->id, 'from' => '2027-02-10', 'to' => '2027-02-20'])->assertSessionHasNoErrors();
    ($this->forget)();

    expect(($this->waits)($this->bongani))->toBe(['cost Diesel'])
        ->and(app(Access::class)->may($this->bongani, 'costs.agree', $this->at['ward']))->toBeTrue()
        // Nothing else of her work goes along.
        ->and(app(Access::class)->may($this->bongani, 'people.manage', $this->at['ward']))->toBeFalse()
        ->and(app(Access::class)->may($this->bongani, 'farmers.write', $this->at['ward']))->toBeFalse();
    $cost = Cost::sole();
    $this->costs->decide($this->bongani, $cost, true, null);
    expect($cost->refresh()->agreed_by)->toBe('Bongani, for Naledi');

    // What she asked for herself is never decided by who stands in for her.
    $own = ($this->cost)($this->naledi, 60000);
    expect(($this->waits)($this->bongani))->toBe([])->and(($this->waits)($this->themba))->toBe(['cost Diesel'])
        ->and(fn () => $this->costs->decide($this->bongani, $own, true, null))->toThrow(MoneyWrong::class, 'Another person decides');

    // It ends by itself.
    $this->travelTo('2027-02-21 09:00');
    ($this->forget)();
    expect(app(Access::class)->may($this->bongani, 'costs.agree', $this->at['ward']))->toBeFalse();
});

it('never gives two rights to one person that must stay apart, also not for a holiday', function (): void {
    $stand = app(StandIns::class);
    expect(fn () => $stand->ask($this->johan, $this->lerato, today(), today()->addDay()))->toThrow(Wrong::class, 'must be two people')
        ->and(fn () => $stand->ask($this->johan, $this->nomsa, today(), today()->addDay()))->toThrow(Wrong::class, 'cannot do this')
        ->and(fn () => $stand->ask($this->johan, $this->johan, today(), today()->addDay()))->toThrow(Wrong::class)
        ->and(fn () => $stand->ask($this->johan, $this->mary, today(), today()->addDays(60)))->toThrow(Wrong::class, 'too long')
        ->and(fn () => $stand->ask($this->sipho, $this->naledi, today(), today()->addDay()))->toThrow(Wrong::class, 'Nobody waits for your yes');

    // A role that somebody gets later ends it too.
    $one = $stand->ask($this->johan, $this->ceo, today(), today()->addDays(5));
    expect($one->state)->toBe('asks')->and(app(Access::class)->may($this->ceo, 'payments.approve'))->toBeFalse();
    expect(($this->waits)($this->palesa))->toBe(['stand-in Busisiwe says yes for Johan'])
        ->and(fn () => $stand->decide($this->ceo, $one, true, null))->toThrow(Wrong::class);
    $stand->decide($this->palesa, $one, true, null);
    ($this->forget)();
    expect(app(Access::class)->may($this->ceo, 'payments.approve'))->toBeTrue()->and(app(Access::class)->needsSecondStep($this->ceo))->toBeTrue();
    DB::table('assignments')->insert(['id' => Str::uuid7(), 'user_id' => $this->ceo->id, 'role' => 'finance-manager', 'area_id' => Area::nation()->id]);
    ($this->forget)();
    expect(app(Access::class)->may($this->ceo, 'payments.approve'))->toBeFalse();
});

it('needs two different people from an amount on', function (): void {
    app(Settings::class)->put('yes.twice', 2000000);
    $small = ($this->cost)($this->sipho, 1500000);
    expect($this->costs->decide($this->johan, $small, true, null))->toBeTrue();

    $big = ($this->cost)($this->sipho, 3000000, ['what' => 'Water pump']);
    $this->actingAs($this->johan)->post("/hq/yes/cost/{$big->id}", ['yes' => true])->assertSessionHas('notice', 'Your yes is written down. One more person is needed');
    expect($big->refresh()->state)->toBe('asks')->and(($this->waits)($this->johan))->toBe([])->and(($this->waits)($this->mary))->toBe(['cost Water pump'])
        ->and(fn () => $this->costs->decide($this->johan, $big, true, null))->toThrow(Refused::class, 'Your yes is here already');
    $this->actingAs($this->mary)->get('/hq/yes')->assertInertia(fn (Page $page) => $page->where('items.0.first', 'Johan'));

    // Somebody who stands in for the first one is not a second person.
    $stand = app(StandIns::class);
    $stand->decide($this->palesa, $stand->ask($this->johan, $this->ceo, today(), today()->addDays(5)), true, null);
    ($this->forget)();
    expect(fn () => $this->costs->decide($this->ceo, $big, true, null))->toThrow(Refused::class)->and(($this->waits)($this->ceo))->toBe([]);

    expect($this->costs->decide($this->mary, $big, true, null))->toBeTrue()->and($big->refresh()->state)->toBe('agreed');

    // The same for money between two pots.
    $moves = app(Moves::class);
    $move = $moves->ask($this->lerato, ['from' => 'income', 'to' => 'farmers', 'cents' => 2500000, 'reason' => 'For the harvest']);
    expect($moves->decide($this->johan, $move, true, $this->codes->next(), null))->toBeFalse()
        ->and($moves->decide($this->mary, $move, true, $this->codes->next(), null))->toBeTrue()->and($move->refresh()->state)->toBe('agreed');
    // A no needs only one.
    $no = ($this->cost)($this->sipho, 3000000);
    expect($this->costs->decide($this->johan, $no, false, 'Too much'))->toBeTrue()->and($no->refresh()->state)->toBe('refused');
});

it('changes the rules only with two people', function (): void {
    $new = ['alone' => 100000, 'big' => 2000000, 'twice' => 10000000, 'hours' => 24, 'reason' => 'Diesel costs more now'];
    $this->actingAs($this->naledi)->post('/hq/yes/rules', $new)->assertForbidden();
    $this->actingAs($this->johan)->post('/hq/yes/rules', [...$new, 'twice' => 100])->assertSessionHasErrors('work');
    $this->post('/hq/yes/rules', $new)->assertSessionHasNoErrors();
    expect(app(Rules::class)->now()['alone'])->toBe(50000)->and(($this->waits)($this->johan))->toBe([])->and(($this->waits)($this->mary))->toBe(['rules New rules for who says yes']);
    $change = RuleChange::sole();
    $this->post("/hq/yes/rules/{$change->id}", ['yes' => true])->assertSessionHasErrors('work');
    $this->actingAs($this->palesa)->post("/hq/yes/rules/{$change->id}", ['yes' => true])->assertSessionHasNoErrors();
    expect(app(Rules::class)->now())->toBe(['alone' => 100000, 'big' => 2000000, 'twice' => 10000000, 'hours' => 24])
        ->and(HistoryEntry::where('action', 'rules.changed')->sole()->before['alone'])->toBe(50000);
    // The old way for one person is closed.
    $this->actingAs($this->johan)->post('/hq/costs/limits', ['alone' => 1, 'big' => 2])->assertNotFound();
    $this->get('/hq/yes/rules')->assertOk()->assertInertia(fn (Page $page) => $page->where('can', true)->where('now.hours', 24));
});

it('tells who forgot, and who leads when the work stands still', function (): void {
    ($this->cost)($this->sipho, 60000);
    ($this->cost)($this->sipho, 2000000);
    $this->travel(3)->days();
    $this->app->call([new FindAlerts, 'handle']);
    $of = fn (User $who): array => DB::table('alerts')->where('user_id', $who->id)->whereNull('gone_at')->pluck('title')->all();
    expect($of($this->naledi))->toContain('One thing waits too long for your yes: Costs.')
        ->and($of($this->johan))->toContain('One thing waits too long for your yes: Costs.')
        ->and($of($this->ceo))->toContain('One thing waits too long for a yes: Costs.')
        ->and($of($this->nomsa))->toBe([]);
});

it('seals the change history so that nobody can touch it unseen', function (): void {
    $history = app(History::class);
    $seals = app(Seals::class);
    foreach (range(1, 5) as $n) {
        $history->record('test.done', 'test', (string) $n, "Thing {$n}", after: ['n' => $n], actor: $this->sipho);
    }
    $this->travel(1)->hours();
    expect($seals->close())->toBeTrue()->and($seals->close())->toBeFalse();
    $seals->add();
    $first = $seals->state();
    expect($first['lines'])->toBe(HistoryEntry::count())->and($seals->check())->toBe(0)->and($first['sum'])->toHaveLength(64);

    // The next part holds the sum of the one before.
    $history->record('test.done', 'test', '6', 'Thing 6');
    $this->travel(1)->hours();
    (new SealHistory)->handle($seals);
    expect($seals->state()['lines'])->toBe($first['lines'] + 1)->and($seals->state()['sum'])->not->toBe($first['sum'])
        ->and($seals->known(strtoupper(substr($first['sum'], 0, 20))))->not->toBeNull()->and($seals->known(str_repeat('0', 20)))->toBeNull()->and($seals->known('ab'))->toBeNull();

    // Nobody puts a line between sealed lines.
    expect(fn () => DB::transaction(fn () => DB::table('history_entries')->insert(['id' => Str::uuid7(), 'happened_at' => now()->subMinutes(70), 'actor_name' => 'X', 'action' => 'x', 'subject_type' => 'x', 'subject_id' => 'x', 'subject_name' => 'x'])))
        ->toThrow(QueryException::class, 'sealed');

    // Somebody with the keys of the database switches the guard off. The sums still show it.
    $touch = function (string $sql): void {
        DB::unprepared("ALTER TABLE history_entries DISABLE TRIGGER USER; {$sql}; ALTER TABLE history_entries ENABLE TRIGGER USER");
    };
    $touch("UPDATE history_entries SET actor_name = 'Nobody' WHERE subject_id = '3' AND subject_type = 'test'");
    expect($seals->check())->toBe(1)->and($seals->state()['broken'][0]['why'])->toBe('A line was changed');
    $touch("UPDATE history_entries SET actor_name = 'Sipho' WHERE subject_id = '3' AND subject_type = 'test'");
    expect($seals->check())->toBe(0);
    $touch("DELETE FROM history_entries WHERE subject_id = '3' AND subject_type = 'test'");
    expect($seals->check())->toBe(1)->and($seals->state()['broken'][0]['why'])->toBe('Lines are missing');
    // Even new sums do not help without our key.
    DB::table('history_seals')->update(['sum' => null]);
    $seals->add();
    DB::table('history_seals')->where('number', 1)->update(['seal' => hash('sha256', 'guess')]);
    expect($seals->check())->toBe(1)->and($seals->state()['broken'][0]['why'])->toBe('The seal is not ours')->and($seals->known(substr($first['sum'], 0, 20)))->toBeNull();
});

it('gives the auditor a file of the history, and writes that down', function (): void {
    app(History::class)->record('test.done', 'test', '1', '=SUM(A1)', actor: $this->sipho);
    $file = $this->actingAs($this->nomsa)->get('/hq/history/export?from=2027-02-10&to=2027-02-10')->assertOk()->streamedContent();
    expect($file)->toContain("'=SUM(A1)")->toContain('Print of this line')->and(HistoryEntry::where('action', 'history.export')->exists())->toBeTrue();
    $this->actingAs($this->naledi)->get('/hq/history/export?from=2027-02-10&to=2027-02-10')->assertForbidden();
    $this->actingAs($this->nomsa)->get('/hq/history')->assertInertia(fn (Page $page) => $page->component('hq/History')->has('proof.lines')->where('known', null));
    $this->post('/hq/history/known', ['sum' => 'abcdabcdabcdabcd'])->assertRedirect();
    $this->get('/hq/history')->assertInertia(fn (Page $page) => $page->where('known.ok', false));
});

it('lets an auditor look at the whole way of things chosen by chance', function (): void {
    foreach (range(1, 12) as $n) {
        $cost = ($this->cost)($this->sipho, 60000 + $n, ['what' => "Thing {$n}"]);
        $this->costs->decide($this->naledi, $cost, true, null);
    }
    $this->actingAs($this->nomsa)->post('/hq/audit', ['name' => 'Costs in February', 'area' => $this->at['region']->id, 'from' => '2027-02-01', 'to' => '2027-02-10'])->assertRedirect();
    $audit = Audit::sole();
    $this->post("/hq/audit/{$audit->id}/samples", ['kind' => 'cost', 'many' => 5])->assertSessionHasNoErrors();
    $sample = $audit->samples()->sole();
    expect((int) $sample->total)->toBe(12)->and($sample->items)->toHaveCount(5);
    // The same word gives the same choice.
    $again = app(ProofParts::class)->find('cost')->pick($audit->area_path, '2027-02-01', '2027-02-10', 5, $sample->seed);
    expect(array_column($again['rows'], 'id'))->toBe($sample->items->pluck('about')->all());

    $item = $sample->items[0];
    $trail = $this->getJson("/hq/audit/trail/cost/{$item->about}")->assertOk()->json('trail');
    expect(array_column($trail['steps'], 'who'))->toBe(['Sipho', 'Naledi', null])->and(collect($trail['checks'])->firstWhere('ok', false)['words'])->toBe('There is no photo of a receipt.');
    $this->post("/hq/audit/items/{$item->id}", ['ok' => false])->assertSessionHasErrors('note');
    $this->post("/hq/audit/items/{$item->id}", ['ok' => false, 'note' => 'No photo'])->assertSessionHasNoErrors();
    $this->post("/hq/audit/{$audit->id}/close", ['words' => 'Most things are right.'])->assertSessionHasErrors('work');
    foreach ($sample->items->skip(1) as $one) {
        $this->post("/hq/audit/items/{$one->id}", ['ok' => true])->assertSessionHasNoErrors();
    }
    $this->post("/hq/audit/{$audit->id}/close", ['words' => 'Most things are right.'])->assertSessionHasNoErrors();
    // A closed audit stays as it is.
    $this->post("/hq/audit/items/{$item->id}", ['ok' => true])->assertSessionHasErrors('work');
    $this->get('/hq/audit')->assertInertia(fn (Page $page) => $page->component('approvals/Audits')->where('audits.0.seen', 5)->where('audits.0.wrong', 1)->where('can', true));
    // Who leads the nation reads the report, and writes nothing.
    $this->actingAs($this->ceo)->get("/hq/audit/{$audit->id}")->assertOk()->assertInertia(fn (Page $page) => $page->where('can', false));
    $this->post('/hq/audit', ['name' => 'Mine'])->assertForbidden();
    $this->actingAs($this->naledi)->get('/hq/audit')->assertForbidden();
});

it('asks one person, keeps every word, and is finished only with an answer', function (): void {
    $ask = ['what' => 'finding', 'weight' => 3, 'title' => 'Receipts are missing', 'words' => 'Five costs have no photo.', 'to' => $this->naledi->id, 'due' => '2027-02-17'];
    $this->actingAs($this->nomsa)->post('/hq/audit/points', [...$ask, 'to' => $this->nomsa->id])->assertSessionHasErrors('work');
    $this->post('/hq/audit/points', $ask)->assertSessionHasNoErrors();
    $point = Point::sole();
    $this->getJson('/hq/audit/people?name=nal')->assertJsonPath('people.0.name', 'Naledi');
    $this->post("/hq/audit/points/{$point->id}/judge", ['done' => true])->assertSessionHasErrors('work');

    $this->actingAs($this->bongani)->get("/hq/audit/points/{$point->id}")->assertNotFound();
    $this->actingAs($this->naledi)->get('/hq/yes')->assertInertia(fn (Page $page) => $page->has('questions', 1)->where('yes', 1));
    $this->post("/hq/audit/points/{$point->id}/answer", ['words' => 'Here they are.', 'file' => UploadedFile::fake()->create('run.php', 3, 'text/x-php')])->assertSessionHasErrors('file');
    $this->post("/hq/audit/points/{$point->id}/answer", ['words' => 'Here they are.', 'file' => realFile('receipts.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF")])->assertSessionHasNoErrors();
    $said = $point->words()->where('what', 'answered')->sole();
    $this->actingAs($this->nomsa)->get("/hq/audit/points/{$point->id}/files/{$said->id}")->assertOk()->assertDownload('receipts.pdf');
    $this->actingAs($this->bongani)->get("/hq/audit/points/{$point->id}/files/{$said->id}")->assertNotFound();
    expect(fn () => DB::transaction(fn () => DB::table('audit_words')->update(['words' => 'x'])))->toThrow(QueryException::class, 'cannot be changed');

    $this->actingAs($this->nomsa)->post("/hq/audit/points/{$point->id}/judge", ['done' => false, 'words' => 'One is missing', 'due' => '2027-02-20'])->assertSessionHasNoErrors();
    expect($point->refresh()->state)->toBe('asked');
    $this->travelTo('2027-02-22 09:00');
    $this->app->call([new FindAlerts, 'handle']);
    expect(DB::table('alerts')->where('user_id', $this->naledi->id)->where('tone', 'bad')->pluck('title')->all())->toContain('The auditor asks: Receipts are missing');
    $this->actingAs($this->naledi)->post("/hq/audit/points/{$point->id}/answer", ['words' => 'Now all of them.'])->assertSessionHasNoErrors();
    $this->actingAs($this->nomsa)->post("/hq/audit/points/{$point->id}/judge", ['done' => true])->assertSessionHasNoErrors();
    expect($point->refresh()->state)->toBe('done')->and($point->words()->count())->toBe(4);
});

it('shows what is not usual as a question, and only once', function (): void {
    foreach (range(1, 3) as $n) {
        ($this->cost)(person('field-officer', $this->at['ward'], "Person {$n}"), 30000, ['what' => 'Twin'], 'costs/x.jpg');
    }
    foreach ([12, 11, 10] as $n => $day) {
        $this->travelTo("2027-02-{$day} 09:00");
        ($this->cost)($this->sipho, 49000 + $n, ['day' => "2027-02-{$day}"], 'costs/x.jpg');
    }
    $this->travelTo('2027-02-12 09:00');
    foreach (range(1, 3) as $n) {
        $farmer = app(Farmers::class)->add($this->sipho, $this->at['ward'], ['name' => "Farmer {$n}", 'farms' => ['crops'], 'phone' => null, 'answers' => []]);
        $way = app(Ways::class)->ask($this->sipho, $farmer, ['kind' => 'bank', 'bank' => 'fnb', 'number' => '62000000011', 'holder' => 'One']);
        app(Ways::class)->decide($this->naledi, $way, true, null);
    }
    $this->app->call([new FindOdd, 'handle']);
    $titles = DB::table('odd_things')->orderBy('title')->pluck('title')->all();
    expect($titles)->toHaveCount(3)->and(implode(' ', $titles))->toContain('Twin: R 300')->toContain('3 costs of Sipho are just below')->toContain('3 farmers get their money on one account, ending with 0011');

    $one = DB::table('odd_things')->where('title', 'like', 'Twin%')->value('id');
    $this->actingAs($this->naledi)->get('/hq/audit/odd')->assertForbidden();
    $this->actingAs($this->nomsa)->post("/hq/audit/odd/{$one}", ['note' => 'Three cars'])->assertSessionHasNoErrors();
    $this->app->call([new FindOdd, 'handle']);
    $this->get('/hq/audit/odd')->assertOk()->assertInertia(fn (Page $page) => $page->component('approvals/Odd')->has('things', 2));
});

it('sends the yes of a manager from the field app, once', function (): void {
    $cost = ($this->cost)($this->sipho, 60000);
    $parts = app(FieldParts::class);
    $news = $parts->newsFor($this->naledi, [])['yes']['value'];
    expect($news)->toHaveCount(1)->and($news[0]['title'])->toBe('Diesel');
    $say = fn (array $data) => $parts->do('yes.say', $this->naledi, ['kind' => 'cost', 'id' => $cost->id, ...$data], now());
    expect($say(['yes' => false])['status'])->toBe('refused')
        ->and($say(['yes' => true]))->toBe(['status' => 'done'])
        ->and($say(['yes' => true]))->toBe(['status' => 'refused', 'message' => 'Somebody decided already.'])
        ->and($parts->do('yes.say', $this->naledi, ['kind' => 'move', 'id' => $cost->id, 'yes' => true], now())['status'])->toBe('refused')
        ->and($parts->newsFor($this->naledi, [])['yes']['value'])->toBe([]);
});

it('keeps the auditor away from everything that changes the work of others', function (): void {
    $auditor = app(Roles::class)->find('internal-auditor');
    expect(array_diff($auditor->abilities, ['history.see', 'audit.write', 'audit.see', 'payments.see', 'people.see', 'farmers.see', 'reports.see']))->toBe([])
        ->and(Roles::clash(['audit.write', 'payments.approve']))->not->toBeNull();
    $this->actingAs($this->nomsa)->get('/hq/yes/away')->assertInertia(fn (Page $page) => $page->where('passes', false)->where('people', []));
    expect(StandIn::count())->toBe(0);
});

it('takes the stand-in away when the module is off', function (): void {
    app(StandIns::class)->ask($this->naledi, $this->bongani, today(), today()->addDays(3));
    app(ModuleManager::class)->switch('approvals', false);
    ($this->forget)();
    expect(app(Access::class)->may($this->bongani, 'costs.agree', $this->at['ward']))->toBeFalse();
});
