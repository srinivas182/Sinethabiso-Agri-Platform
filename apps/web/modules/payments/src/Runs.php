<?php

namespace Modules\Payments;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Votes;
use App\Platform\Settings\Settings;
use App\Platform\SignIn\SecondStep;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Modules\Messages;
use Modules\Weighing\Weighing;

/** From what farmers earned to money on its way. One person prepares, another one agrees, and we never hold a cent. */
class Runs
{
    public function __construct(private readonly History $history, private readonly Settings $settings, private readonly SecondStep $second, private readonly Access $access, private readonly Votes $votes) {}

    /** Null: no service yet. Then a file goes to the bank. */
    public function payer(): ?Payer
    {
        // A real service takes this place when Sinethabiso has chosen one.
        return $this->settings->get('payments.example') === true && ! app()->isProduction() ? new ExamplePayer : null;
    }

    /** @param array{name: string, until: string, how: string} $data */
    public function start(User $by, Area $area, array $data): Run
    {
        if ($data['how'] === 'service' && $this->payer() === null) {
            throw new Wrong('No service is connected that can pay. Choose the file for the bank.');
        }
        $run = DB::transaction(function () use ($by, $area, $data): Run {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('payments.start'))");
            $open = Run::query()->join('areas', 'areas.id', '=', 'pay_runs.area_id')->whereIn('state', ['counting', 'draft', 'asks'])
                ->where(fn ($query) => $query->where('areas.path', 'like', $area->path.'%')->orWhereRaw("? LIKE areas.path || '%'", [$area->path]))->value('pay_runs.name');
            if ($open !== null) {
                throw new Wrong("\"{$open}\" is still open for these farmers. Finish it first.");
            }
            $wards = Area::query()->where('level', 'ward')->where('path', 'like', $area->path.'%')->pluck('id');
            if ($wards->isEmpty()) {
                throw new Wrong('There is no ward here.');
            }
            $run = Run::create(['name' => trim($data['name']), 'area_id' => $area->id, 'until_on' => $data['until'], 'how' => $data['how'], 'wards' => $wards->count(), 'example' => $data['how'] === 'service' && $this->payer() instanceof ExamplePayer, 'made_by_id' => $by->id, 'made_by' => $by->name]);
            foreach ($wards->chunk(1000) as $some) {
                DB::table('pay_run_wards')->insert($some->map(fn (string $one): array => ['run_id' => $run->id, 'area_id' => $one])->values()->all());
            }
            $this->history->record('pay-run.made', 'pay-run', $run->id, $run->name, after: ['area' => $area->name, 'until' => $data['until']], actor: $by);

            return $run;
        });
        $this->each($run, fn (string $ward): object => new CollectWard($run->id, $ward));

        return $run;
    }

    /** Called by each ward that is counted. The last one closes the list. */
    public function counted(string $run): void
    {
        $left = DB::table('pay_run_wards')->where('run_id', $run)->whereNull('counted_at')->exists();
        if ($left || Run::whereKey($run)->where('state', 'counting')->update(['state' => 'draft']) === 0) {
            return;
        }
        $this->sums(Run::findOrFail($run));
    }

    public function sums(Run $run): void
    {
        $sum = DB::selectOne("SELECT coalesce(sum(farmers), 0) AS farmers, coalesce(sum(gross), 0) AS gross, coalesce(sum(net), 0) AS net, coalesce(sum((left_out->>'way')::int), 0) AS way, coalesce(sum((left_out->>'price')::int), 0) AS price, coalesce(sum((left_out->>'asked')::int), 0) AS asked FROM pay_run_wards WHERE run_id = ?", [$run->id]);
        $run->update(['farmers' => (int) $sum->farmers, 'gross' => (int) $sum->gross, 'net' => (int) $sum->net, 'left_out' => ['way' => (int) $sum->way, 'price' => (int) $sum->price, 'asked' => (int) $sum->asked]]);
    }

    /** One farmer comes out of the list, and what she earned waits for the next time. */
    public function takeOut(User $by, Payment $payment, string $why): void
    {
        DB::transaction(function () use ($by, $payment, $why): void {
            $run = $this->lock($payment->run_id);
            if ($run->state !== 'draft') {
                throw new Wrong('This list was given to the second person already.');
            }
            $payment = $run->payments()->where('number', $payment->number)->with('farmer')->lockForUpdate()->firstOrFail();
            $this->release([$payment]);
            $payment->delete();
            DB::update('UPDATE pay_run_wards SET farmers = farmers - 1, gross = gross - ?, net = net - ? WHERE run_id = ? AND area_id = ?', [$payment->gross, $payment->net, $run->id, $payment->area_id]);
            $this->sums($run);
            $this->history->record('payment.out', 'farmer', $payment->farmer_id, $payment->farmer->number, before: ['payment' => $payment->number], reason: $why, actor: $by);
            CountMoney::dispatch($payment->area_id)->afterCommit();
        });
    }

    /** To the second person. From now on every change breaks the seal. */
    public function ask(User $by, Run $run): void
    {
        DB::transaction(function () use ($by, $run): void {
            $run = $this->lock($run->id);
            match (true) {
                $run->state !== 'draft' => throw new Wrong('This is not open any more.'),
                $run->farmers === 0 => throw new Wrong('There is nobody to pay in this list.'),
                default => null,
            };
            $seals = $this->seals($run);
            foreach (array_chunk(array_keys($seals), 1000) as $wards) {
                DB::update('UPDATE pay_run_wards SET seal = s.seal FROM unnest(?::uuid[], ?::text[]) AS s(area, seal) WHERE run_id = ? AND area_id = s.area', ['{'.implode(',', $wards).'}', '{'.implode(',', array_map(fn (string $ward): string => $seals[$ward], $wards)).'}', $run->id]);
            }
            $run->update(['state' => 'asks', 'seal' => $this->sealOf($seals), 'why' => null]);
            $this->history->record('pay-run.asked', 'pay-run', $run->id, $run->name, after: ['farmers' => $run->farmers, 'rand' => round($run->net / 100, 2)], actor: $by);
        });
    }

    /**
     * Never by the person who prepared it, never for the own money, and only with the second step.
     *
     * @return bool False when one more person is needed
     */
    public function agree(User $by, Run $run, string $code): bool
    {
        if ($this->access->sameSide($by, $run->made_by_id, 'payments.approve')) {
            throw new Wrong('You prepared this list. Another person agrees to it.');
        }
        if (! $this->second->check($by, $code)) {
            throw new Wrong('This number is not right. Look at the app on your phone.');
        }
        $run = DB::transaction(function () use ($by, $run): ?Run {
            $run = $this->lock($run->id);
            match (true) {
                $run->state !== 'asks' => throw new Wrong('This does not wait for a second person any more.'),
                $run->seal !== $this->sealOf($this->seals($run)) => throw new Wrong('Something in this list changed after it was prepared. Send it back.'),
                $run->payments()->whereIn('farmer_id', DB::table('farmers')->where('user_id', $by->id)->select('id'))->exists() => throw new Wrong('You are in this list yourself. Another person agrees to it.'),
                default => null,
            };
            if (! $this->votes->enough($by, 'pay-run', $run->id, $run->name, $run->net, 'payments.approve', (string) $run->seal)) {
                return null;
            }
            $run->update(['state' => $run->how === 'service' ? 'sending' : 'agreed', 'agreed_by' => $this->access->signature($by, 'payments.approve'), 'agreed_at' => now()]);
            event(new RunMoved($run, RunMoved::AGREED));
            $this->history->record('pay-run.agreed', 'pay-run', $run->id, $run->name, after: ['farmers' => $run->farmers, 'rand' => round($run->net / 100, 2)], actor: $by);

            return $run;
        });
        if ($run === null) {
            return false;
        }
        if ($run->how === 'service') {
            $this->each($run, fn (string $ward): object => new SendWard($run->id, $ward));
        }

        return true;
    }

    public function back(User $by, Run $run, string $why): void
    {
        DB::transaction(function () use ($by, $run, $why): void {
            $run = $this->lock($run->id);
            if ($run->state !== 'asks') {
                throw new Wrong('This does not wait for a second person any more.');
            }
            $run->update(['state' => 'draft', 'seal' => null, 'why' => $why]);
            $this->history->record('pay-run.back', 'pay-run', $run->id, $run->name, reason: $why, actor: $by);
        });
    }

    /** The whole list goes away before any money moved. */
    public function drop(User $by, Run $run): void
    {
        DB::transaction(function () use ($by, $run): void {
            $run = $this->lock($run->id);
            if (! in_array($run->state, ['counting', 'draft', 'asks'], true)) {
                throw new Wrong('The money is on its way already.');
            }
            $run->update(['state' => 'gone']);
            $this->history->record('pay-run.gone', 'pay-run', $run->id, $run->name, actor: $by);
        });
        $this->each($run, fn (string $ward): object => new DropWard($run->id, $ward));
    }

    public function dropWard(Run $run, string $ward): void
    {
        $run->payments()->where('area_id', $ward)->where('state', 'ready')->chunkById(500, function ($some) use ($run): void {
            DB::transaction(function () use ($some, $run): void {
                $some = $run->payments()->whereIn('number', $some->modelKeys())->lockForUpdate()->get()->all();
                $this->release($some);
                $run->payments()->whereIn('number', array_map(fn (Payment $one): string => $one->number, $some))->delete();
            });
        }, 'number');
        CountMoney::dispatch($ward);
    }

    /**
     * Puts the payments of one ward on their way, 200 at a time. Each is written down as sent before the service hears of it,
     * and the service knows our number. So a broken line never pays twice.
     */
    public function send(Run $run, string $ward): void
    {
        $payer = $this->payer();
        if ($run->state !== 'sending' || $payer === null || $run->example !== $payer instanceof ExamplePayer) {
            return;
        }
        $seal = DB::table('pay_run_wards')->where('run_id', $run->id)->where('area_id', $ward)->value('seal');
        if ($seal !== ($this->seals($run, $ward)[$ward] ?? null)) {
            // Somebody changed the list behind our back. Nothing more goes out.
            Run::whereKey($run->id)->update(['state' => 'stopped', 'why' => 'The list changed after it was agreed']);
            Log::critical('A payment list changed after it was agreed', ['run' => $run->id, 'ward' => $ward]);

            return;
        }
        $last = '';
        do {
            $some = DB::transaction(function () use ($run, $ward, $last) {
                $some = $run->payments()->where('area_id', $ward)->where('number', '>', $last)->where(fn ($query) => $query->where('state', 'ready')->orWhere(fn ($query) => $query->where('state', 'sent')->whereNull('service_id')))->orderBy('number')->limit(200)->lockForUpdate()->get();
                $run->payments()->whereIn('number', $some->modelKeys())->update(['state' => 'sent', 'sent_at' => now()]);

                return $some;
            });
            if ($some->isNotEmpty()) {
                $last = $some->last()->number;
                $orders = $this->orders($some->all());
                $this->heard($run, $orders === [] ? [] : $payer->pay($orders));
            }
        } while ($some->count() === 200 && Run::whereKey($run->id)->value('state') === 'sending');
        DB::table('pay_run_wards')->where('run_id', $run->id)->where('area_id', $ward)->update(['sent_at' => now()]);
        $this->finish($run);
    }

    /**
     * Where each payment goes. Who said "this was not me" since then is not paid there.
     *
     * @param  list<Payment>  $payments
     * @return list<array{number: string, kind: string, details: array<string, string>, cents: int}>
     */
    public function orders(array $payments): array
    {
        $ways = PayWay::query()->whereIn('id', array_map(fn (Payment $one): string => $one->way_id, $payments))->get()->keyBy('id');
        $orders = [];
        foreach ($payments as $one) {
            $way = $ways[$one->way_id] ?? null;
            if ($way === null || $way->state !== 'agreed' || $way->farmer_id !== $one->farmer_id || ! hash_equals($way->hash, Ways::print($way->kind, $way->details))) {
                $this->fail(null, $one, 'stopped');

                continue;
            }
            $orders[] = ['number' => $one->number, 'kind' => $way->kind, 'details' => $way->details, 'cents' => $one->net];
        }

        return $orders;
    }

    /** @param array<string, array{state: string, id: string|null, why: string|null}> $answers */
    public function heard(Run $run, array $answers): void
    {
        $paid = array_keys(array_filter($answers, fn (array $one): bool => $one['state'] === 'paid'));
        foreach ($answers as $number => $one) {
            if ($one['state'] === 'sent') {
                $run->payments()->where('number', $number)->update(['service_id' => $one['id']]);
            } elseif ($one['state'] === 'failed') {
                $payment = $run->payments()->where('number', $number)->first();
                $payment !== null && $this->fail(null, $payment, in_array($one['why'], Payment::FAILS, true) ? $one['why'] : 'other');
            }
        }
        if ($paid !== []) {
            DB::update('UPDATE payments SET state = ?, done_at = ?, service_id = a.id, updated_at = ? FROM unnest(?::text[], ?::text[]) AS a(number, id) WHERE payments.number = a.number AND made_on = ? AND run_id = ? AND state = ?',
                ['paid', now(), now(), '{'.implode(',', $paid).'}', '{'.implode(',', array_map(fn (string $one): string => (string) $answers[$one]['id'], $paid)).'}', $run->created_at->toDateString(), $run->id, 'sent']);
            DB::table('farmers')->whereIn('id', $run->payments()->whereIn('number', $paid)->select('farmer_id'))->update(['updated_at' => now()]);
        }
    }

    /** It came back. What she earned waits again for the next list, and a wrong account is not used a second time. */
    public function fail(?User $by, Payment $payment, string $why): void
    {
        DB::transaction(function () use ($by, $payment, $why): void {
            $payment = Payment::query()->where('number', $payment->number)->where('made_on', $payment->made_on->toDateString())->with('farmer')->lockForUpdate()->firstOrFail();
            if (! in_array($payment->state, ['sent', 'paid'], true)) {
                throw new Wrong('This payment did not go out.');
            }
            $was = $payment->state;
            $payment->update(['state' => 'failed', 'why' => $why, 'done_at' => now()]);
            event(new CameBack($payment, $was === 'paid' && $payment->run->state === 'done'));
            $this->release([$payment]);
            if (in_array($why, ['account', 'phone', 'name'], true)) {
                PayWay::whereKey($payment->way_id)->where('state', 'agreed')->update(['state' => 'stopped', 'why' => 'A payment came back', 'updated_at' => now()]);
            }
            $this->history->record('payment.failed', 'farmer', $payment->farmer_id, $payment->farmer->number, after: ['payment' => $payment->number, 'why' => $why], actor: $by);
            DB::table('farmers')->where('id', $payment->farmer_id)->update(['updated_at' => now()]);
            CountMoney::dispatch($payment->area_id)->delay(5)->afterCommit();
        });
    }

    /** The bank says that the rest of the file is paid. */
    public function arrived(User $by, Run $run): void
    {
        DB::transaction(function () use ($by, $run): void {
            $run = $this->lock($run->id);
            if ($run->state !== 'sending' || $run->how !== 'file') {
                throw new Wrong('First give the file to the bank.');
            }
            $run->payments()->where('state', 'sent')->update(['state' => 'paid', 'done_at' => now()]);
            DB::table('farmers')->whereIn('id', $run->payments()->where('state', 'paid')->select('farmer_id'))->update(['updated_at' => now()]);
            $this->history->record('pay-run.arrived', 'pay-run', $run->id, $run->name, actor: $by);
        });
        $this->finish($run->refresh());
    }

    /** Wards where the line broke go again. The same numbers are never paid twice. */
    public function again(Run $run): void
    {
        foreach (array_chunk(DB::table('pay_run_wards')->where('run_id', $run->id)->whereNull('sent_at')->pluck('area_id')->all(), 500) as $wards) {
            Queue::bulk(array_map(fn (string $ward): object => new SendWard($run->id, $ward), $wards));
        }
    }

    public function finish(Run $run): void
    {
        if ($run->payments()->whereIn('state', ['ready', 'sent'])->exists()) {
            return;
        }
        $done = DB::transaction(function () use ($run): bool {
            if (Run::whereKey($run->id)->where('state', 'sending')->update(['state' => 'done', 'updated_at' => now()]) === 0) {
                return false;
            }
            event(new RunMoved($run->refresh(), RunMoved::DONE));

            return true;
        });
        if (! $done) {
            return;
        }
        $this->each($run, fn (string $ward): object => new CountMoney($ward));
        $this->tell($run);
    }

    private function tell(Run $run): void
    {
        if (! app(ModuleManager::class)->isOn('messages')) {
            return;
        }
        $messages = app(Messages\Messages::class);
        // An example never sends a real SMS about money.
        if ($run->example && ! $messages->post() instanceof Messages\ExamplePost) {
            return;
        }
        try {
            $messages->write(null, $run->area, ['topic' => 'other', 'farms' => [], 'texts' => ['en' => $messages->words('sms.paid')], 'urgent' => false, 'at' => null], "payrun:{$run->id}");
        } catch (Messages\Wrong $wrong) {
            Log::info('No message about a payment', ['run' => $run->id, 'why' => $wrong->getMessage()]);
        }
    }

    /**
     * The file for the bank, line by line, so that a million lines need no memory. Everybody in it is on the way from now on.
     *
     * @return \Generator<int, list<string>>
     */
    public function file(User $by, Run $run, string $code): \Generator
    {
        if (! $this->second->check($by, $code)) {
            throw new Wrong('This number is not right. Look at the app on your phone.');
        }
        DB::transaction(function () use ($by, $run): void {
            $run = $this->lock($run->id);
            match (true) {
                $run->how !== 'file' || ! in_array($run->state, ['agreed', 'sending'], true) => throw new Wrong('This list is not agreed.'),
                $run->seal !== $this->sealOf($this->seals($run)) => throw new Wrong('Something in this list changed after it was agreed. Nobody is paid with it.'),
                default => null,
            };
            $run->payments()->where('state', 'ready')->update(['state' => 'sent', 'sent_at' => now()]);
            $run->update(['state' => 'sending', 'file_at' => now(), 'file_by' => $by->name]);
            $this->history->record('pay-run.file', 'pay-run', $run->id, $run->name, after: ['farmers' => $run->farmers, 'rand' => round($run->net / 100, 2)], actor: $by);
        });

        return $this->lines($run);
    }

    /** @return \Generator<int, list<string>> */
    private function lines(Run $run): \Generator
    {
        yield ['Payment', 'Way', 'Bank', 'Branch', 'Account or phone', 'Name', 'Rand', 'Words for the farmer'];
        foreach ($run->payments()->where('state', 'sent')->orderBy('number')->lazyById(500, 'number') as $one) {
            foreach ($this->orders([$one]) as $order) {
                $bank = Ways::BANKS[$order['details']['bank'] ?? ''] ?? ['', ''];
                // A name that starts like a sum must not count in a spreadsheet.
                $name = (string) preg_replace('/^[=+\-@\t\r]+/', '', $order['details']['holder'] ?? '');
                yield [$order['number'], ['bank' => 'Bank account', 'shap' => 'PayShap', 'cash' => 'Cash by phone'][$order['kind']], $bank[0], $bank[1], $order['details']['number'], $name, number_format($order['cents'] / 100, 2, '.', ''), $order['number']];
            }
        }
    }

    /**
     * What a bank statement says about our payments. Our number and the amount must both fit.
     *
     * @param  array<string, array{cents: int, day: string}>  $lines  Number => what left the account
     * @return array<string, string> Number => ok, amount (another amount), twice (it left before), or none (we do not know it)
     */
    public function banked(array $lines): array
    {
        return DB::transaction(function () use ($lines): array {
            $days = array_values(array_unique(array_filter(array_map(fn (string $one): ?string => Weighing::dayOf(substr($one, 1))?->toDateString(), array_keys($lines)))));
            $known = $days === [] ? collect() : Payment::query()->whereIn('number', array_keys($lines))->whereIn('made_on', $days)->orderBy('number')->lockForUpdate()->get(['number', 'made_on', 'run_id', 'farmer_id', 'net', 'state', 'banked_on'])->keyBy('number');
            $all = $good = [];
            foreach ($lines as $number => $line) {
                $one = $known[$number] ?? null;
                $all[$number] = match (true) {
                    $one === null || $one->state === 'ready' => 'none',
                    $one->banked_on !== null => 'twice',
                    $one->net !== $line['cents'] => 'amount',
                    default => 'ok',
                };
                if ($all[$number] === 'ok') {
                    $good[$number] = $line['day'];
                }
            }
            if ($good !== []) {
                DB::update("UPDATE payments SET banked_on = a.day, state = CASE WHEN state = 'sent' THEN 'paid' ELSE state END, done_at = coalesce(done_at, now()), updated_at = now() FROM unnest(?::text[], ?::date[]) AS a(number, day) WHERE payments.number = a.number AND made_on = ANY(?::date[])",
                    ['{'.implode(',', array_keys($good)).'}', '{'.implode(',', $good).'}', '{'.implode(',', $days).'}']);
                DB::table('farmers')->whereIn('id', $known->only(array_keys($good))->pluck('farmer_id'))->update(['updated_at' => now()]);
            }

            return $all;
        });
    }

    public function question(User $by, Payment $payment, string $words): void
    {
        DB::transaction(function () use ($by, $payment, $words): void {
            if (in_array($payment->state, ['paid', 'failed', 'sent'], true) === false) {
                throw new Wrong('This payment did not go out yet.');
            }
            $payment->update(['asked_at' => now(), 'asked' => $words, 'answer' => null, 'answered_by' => null]);
            $this->history->record('payment.question', 'farmer', $payment->farmer_id, $payment->farmer->number, after: ['payment' => $payment->number], actor: $by);
            DB::table('farmers')->where('id', $payment->farmer_id)->update(['updated_at' => now()]);
        });
    }

    public function answer(User $by, Payment $payment, string $words): void
    {
        DB::transaction(function () use ($by, $payment, $words): void {
            if ($payment->asked_at === null || $payment->answer !== null) {
                throw new Wrong('Somebody answered already.');
            }
            $payment->update(['answer' => $words, 'answered_by' => $by->name]);
            $this->history->record('payment.answer', 'farmer', $payment->farmer_id, $payment->farmer->number, after: ['payment' => $payment->number], actor: $by);
            DB::table('farmers')->where('id', $payment->farmer_id)->update(['updated_at' => now()]);
        });
    }

    /**
     * The slips may be paid again, and what was taken off is owed again.
     *
     * @param  list<Payment>  $payments
     */
    private function release(array $payments): void
    {
        foreach ($payments as $one) {
            $slips = array_column($one->lines, 'slip');
            DB::table('paid_slips')->whereIn('slip', $slips)->whereIn('weighed_on', array_values(array_unique(array_column($one->lines, 'day'))))->where('payment', $one->number)->delete();
            foreach ($one->backs as $back) {
                DB::update("UPDATE pay_backs SET \"left\" = \"left\" + ?, state = CASE WHEN state = 'done' THEN 'agreed' ELSE state END, updated_at = now() WHERE id = ?", [$back['cents'], $back['id']]);
            }
        }
    }

    /** @return array<string, string> Ward => a seal over who gets how much on which account */
    private function seals(Run $run, ?string $ward = null): array
    {
        $rows = DB::select("SELECT p.area_id, encode(sha256(string_agg(p.number || ':' || p.farmer_id || ':' || p.net || ':' || p.way_id || ':' || coalesce(w.hash, '-'), ',' ORDER BY p.number)::bytea), 'hex') AS print
            FROM payments p LEFT JOIN pay_ways w ON w.id = p.way_id WHERE p.run_id = ? AND p.made_on = ?".($ward === null ? '' : ' AND p.area_id = ?').' GROUP BY p.area_id', [$run->id, $run->created_at->toDateString(), ...($ward === null ? [] : [$ward])]);
        $all = [];
        foreach ($rows as $one) {
            // With our key: who can write in the database still cannot make a seal.
            $all[$one->area_id] = hash_hmac('sha256', $run->id.$one->area_id.$one->print, (string) config('app.key'));
        }
        ksort($all);

        return $all;
    }

    /** @param array<string, string> $seals */
    private function sealOf(array $seals): string
    {
        return hash_hmac('sha256', implode(',', $seals), (string) config('app.key'));
    }

    /** @param callable(string): object $job */
    private function each(Run $run, callable $job): void
    {
        foreach (array_chunk(DB::table('pay_run_wards')->where('run_id', $run->id)->pluck('area_id')->all(), 500) as $wards) {
            Queue::bulk(array_map($job, $wards));
        }
    }

    private function lock(string $run): Run
    {
        return Run::with('area')->whereKey($run)->lockForUpdate()->firstOrFail();
    }
}
