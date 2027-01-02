<?php

namespace Modules\Budgets;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Payments\Payment;
use Modules\Payments\Run;
use Modules\Payments\Runs;

/** The bank is the proof. What fits by our number fits by itself, and a person sees only the rest. */
class Bank
{
    /** Our numbers, also when a bank takes the lines out of them. P is a farmer, C a cost, S something that we sold. */
    private const NUMBER = '/(?<![A-Z0-9])([PCS])(\d{6})[- ]?([2-9A-HJ-NP-Z]{5})[- ]?([2-9A-HJ-NP-Z]{5})(?![A-Z0-9])/';

    public function __construct(private readonly History $history, private readonly Book $book, private readonly Incomes $incomes, private readonly ModuleManager $modules) {}

    /** @param array{name: string, pot: string, number: string} $data */
    public function addAccount(User $by, array $data): BankAccount
    {
        $last = substr((string) preg_replace('/\D/', '', $data['number']), -4);
        if (BankAccount::where('pot', $data['pot'])->exists()) {
            throw new Wrong('This pot has its account already.');
        }

        return DB::transaction(function () use ($by, $data, $last): BankAccount {
            $one = BankAccount::create(['name' => trim($data['name']), 'pot' => $data['pot'], 'last' => $last]);
            $this->history->record('bank.added', 'bank', $one->id, $one->name, after: ['pot' => Pots::ALL[$one->pot], 'ends with' => $last], actor: $by);

            return $one;
        });
    }

    public function bring(User $by, BankAccount $account, UploadedFile $file): BankFile
    {
        $print = (string) hash_file('sha256', $file->getRealPath());
        if (BankFile::where('account_id', $account->id)->where('print', $print)->where('state', '!=', 'failed')->exists()) {
            throw new Wrong('This file was here before.');
        }
        $one = BankFile::create(['account_id' => $account->id, 'name' => Str::limit($file->getClientOriginalName(), 110), 'print' => $print, 'path' => $file->store('statements'), 'by_name' => $by->name]);
        $this->history->record('bank.file', 'bank', $account->id, $account->name, after: ['file' => $one->name], actor: $by);
        ReadStatement::dispatch($one->id);

        return $one;
    }

    /** All of it or nothing. Afterwards the file goes, because it holds the numbers of accounts. */
    public function read(BankFile $file): void
    {
        // The file may lie in a storage far away, and the reader needs it here.
        $path = (string) tempnam(sys_get_temp_dir(), 'bank');
        file_put_contents($path, Storage::readStream((string) $file->path) ?: '');
        try {
            DB::transaction(fn () => $this->take($file, $path));
            $this->fit($file->refresh());
        } catch (Wrong $wrong) {
            $file->update(['state' => 'failed', 'message' => $wrong->getMessage()]);
        } finally {
            @unlink($path);
            Storage::delete((string) $file->path);
            $file->update(['path' => null]);
        }
    }

    private function take(BankFile $file, string $path): void
    {
        $account = BankAccount::whereKey($file->account_id)->lockForUpdate()->firstOrFail();
        $statement = Statement::open($path);
        $seen = $some = [];
        $sum = $count = $new = 0;
        $from = $to = null;
        foreach ($statement->lines() as $line) {
            if ($statement->account !== null && ! str_ends_with((string) preg_replace('/\D/', '', $statement->account), $account->last)) {
                throw new Wrong("This file belongs to another account. This one ends with {$account->last}.");
            }
            $base = hash('sha256', $line['day'].'|'.$line['cents'].'|'.mb_strtoupper((string) preg_replace('/\s/', '', $line['text'])));
            // Two cups of coffee on one day are two lines. The same file again is not.
            $seen[$base] = ($seen[$base] ?? 0) + 1;
            $some[] = ['id' => (string) Str::uuid7(), 'day' => $line['day'], 'account_id' => $account->id, 'file_id' => $file->id, 'cents' => $line['cents'], 'text' => $line['text'], 'print' => $seen[$base] === 1 ? $base : hash('sha256', $base.$seen[$base]), 'ref' => self::number($line['text'])];
            $sum += $line['cents'];
            $count++;
            $from = min($from ?? $line['day'], $line['day']);
            $to = max($to ?? $line['day'], $line['day']);
            if (count($some) === 1000) {
                $new += DB::table('bank_lines')->insertOrIgnore($some);
                $some = [];
            }
        }
        $new += $some === [] ? 0 : DB::table('bank_lines')->insertOrIgnore($some);
        if ($count === 0) {
            throw new Wrong('There is no line in this file.');
        }
        if ($statement->opening !== null && $statement->closing !== null && $statement->opening + $sum !== $statement->closing) {
            throw new Wrong('The lines do not add up to the balance. A part of the file is missing. Get it from the bank again.');
        }
        // A file that starts where the last one did not end: some days are missing.
        $gap = $account->balance_on !== null && $from > $account->balance_on->toDateString() && $statement->opening !== null && $statement->opening !== $account->balance;
        // The first statement says what was there before we started.
        if ($account->balance_on === null && $statement->opening !== null && $statement->opening !== 0) {
            [$debit, $credit] = $statement->opening > 0 ? ['bank', 'start'] : ['start', 'bank'];
            $this->book->write(Area::nation(), Carbon::parse($from), ['debit' => "{$account->pot}.{$debit}", 'credit' => "{$account->pot}.{$credit}", 'cents' => abs($statement->opening), 'about' => 'start', 'id' => $file->id, 'text' => 'What was in the bank before', 'by' => $file->by_name]);
        }
        $file->update(['from_on' => $from, 'to_on' => $to, 'opening' => $statement->opening, 'closing' => $statement->closing, 'lines' => $count, 'new' => $new, 'gap' => $gap, 'state' => 'done']);
        if ($statement->closing !== null && ($account->balance_on === null || $to >= $account->balance_on->toDateString())) {
            $account->update(['balance' => $statement->closing, 'balance_on' => $to]);
        }
    }

    public static function number(string $text): ?string
    {
        return preg_match(self::NUMBER, strtoupper($text), $one) === 1 ? "{$one[1]}{$one[2]}-{$one[3]}-{$one[4]}" : null;
    }

    /** Everything with our number on it. First what left, and then what came back. */
    public function fit(BankFile $file): void
    {
        $account = $file->account;
        foreach (['<', '>'] as $way) {
            $last = '00000000-0000-0000-0000-000000000000';
            do {
                $some = DB::table('bank_lines')->where('file_id', $file->id)->where('state', 'open')->whereNotNull('ref')->where('cents', $way, 0)->where('id', '>', $last)->orderBy('id')->limit(1000)->get();
                foreach ($some->groupBy(fn (object $one): string => $one->ref[0]) as $kind => $lines) {
                    match ((string) $kind) {
                        'P' => $account->pot === Pots::FARMERS && $this->modules->isOn('payments') && ($way === '<' ? $this->paid($lines) : $this->cameBack($lines)),
                        default => $this->ours($account, $lines, (string) $kind),
                    };
                }
                $last = $some->last()->id ?? $last;
            } while ($some->count() === 1000);
        }
        $this->modules->isOn('payments') && Run::query()->where('state', 'sending')->whereIn('id', DB::table('payments')->join('bank_lines', 'bank_lines.ref', '=', 'payments.number')->where('bank_lines.file_id', $file->id)->select('payments.run_id'))->get()->each(fn (Run $one) => app(Runs::class)->finish($one));
        $file->update(['fitted' => DB::table('bank_lines')->where('file_id', $file->id)->where('state', 'done')->count()]);
    }

    /** @param Collection<int, \stdClass> $lines */
    private function paid(Collection $lines): bool
    {
        $first = $lines->unique('ref');
        $answers = app(Runs::class)->banked($first->mapWithKeys(fn (object $one): array => [$one->ref => ['cents' => -(int) $one->cents, 'day' => $one->day]])->all());
        $good = $first->filter(fn (object $one): bool => $answers[$one->ref] === 'ok')->pluck('id')->all();
        $this->done($good, 'payment', by: 'The number');
        foreach (['amount', 'twice', 'none'] as $why) {
            $bad = $first->filter(fn (object $one): bool => $answers[$one->ref] === $why)->pluck('id')->all();
            $why === 'twice' && $bad = [...$bad, ...$lines->whereNotIn('id', $first->pluck('id'))->pluck('id')->all()];
            $bad !== [] && DB::table('bank_lines')->whereIn('id', $bad)->whereIn('day', $lines->pluck('day')->unique())->update(['why' => $why, 'updated_at' => now()]);
        }

        return true;
    }

    /** @param Collection<int, \stdClass> $lines */
    private function cameBack(Collection $lines): bool
    {
        foreach ($lines as $one) {
            $payment = Payment::numbered($one->ref);
            if ($payment !== null && $payment->net === (int) $one->cents && in_array($payment->state, ['sent', 'paid'], true)) {
                app(Runs::class)->fail(null, $payment, 'other');
                $this->done([$one->id], 'payment', by: 'The number');
            }
        }

        return true;
    }

    /** @param Collection<int, \stdClass> $lines */
    private function ours(BankAccount $account, Collection $lines, string $kind): bool
    {
        $known = $kind === 'C' ? Cost::query()->whereIn('number', $lines->pluck('ref'))->get()->keyBy('number') : Income::query()->whereIn('number', $lines->pluck('ref'))->get()->keyBy('number');
        foreach ($lines as $one) {
            $thing = $known[$one->ref] ?? null;
            if ($thing !== null && $thing->pot === $account->pot && $thing->cents === abs((int) $one->cents)) {
                try {
                    $this->match(null, $one->id, $kind === 'C' ? 'cost' : 'income', $thing->id);
                } catch (Wrong) {
                    // A person looks at it.
                }
            }
        }

        return true;
    }

    /** @param list<string> $lines */
    private function done(array $lines, string $about, string $by, ?string $id = null): void
    {
        if ($lines !== []) {
            DB::table('bank_lines')->whereIn('id', $lines)->update(['state' => 'done', 'why' => null, 'about' => $about, 'about_id' => $id ?? DB::raw('ref'), 'by_name' => $by, 'done_at' => now(), 'updated_at' => now()]);
        }
    }

    /**
     * What an open line could be, for a page of lines at once. The same amount, and nearly the same day.
     *
     * @param  Collection<int, \stdClass>  $lines
     * @return array<string, list<array{about: string, id: string, title: string, text: string}>>
     */
    public function ideas(BankAccount $account, Collection $lines): array
    {
        $out = $lines->where('cents', '<', 0)->map(fn (object $one): int => -(int) $one->cents)->unique()->values()->all();
        $in = $lines->where('cents', '>', 0)->map(fn (object $one): int => (int) $one->cents)->unique()->values()->all();
        $costs = Cost::query()->where('state', 'agreed')->whereNull('banked_on')->where('pot', $account->pot)->whereIn('cents', $out)->with('area')->orderByDesc('day')->limit(200)->get();
        $incomes = Income::query()->where('state', 'open')->where('pot', $account->pot)->whereIn('cents', $in)->orderByDesc('day')->limit(200)->get();
        $moves = Move::query()->where('state', 'agreed')->where(fn ($query) => $query->where(fn ($query) => $query->where('from_pot', $account->pot)->whereNull('out_on')->whereIn('cents', $out))->orWhere(fn ($query) => $query->where('to_pot', $account->pot)->whereNull('in_on')->whereIn('cents', $in)))->limit(50)->get();
        $runs = $account->pot === Pots::FARMERS && $this->modules->isOn('payments') ? Run::query()->where('how', 'service')->where('state', 'done')->whereIn('net', $out)->where('created_at', '>', now()->subDays(90))->limit(20)->get() : collect();
        $all = [];
        foreach ($lines as $line) {
            $day = Carbon::parse($line->day);
            $cents = abs((int) $line->cents);
            $near = fn (Carbon $other): bool => abs($day->diffInDays($other)) <= 45;
            if ($line->cents < 0) {
                foreach ($costs->where('cents', $cents)->filter(fn (Cost $one): bool => $near($one->day))->sortBy(fn (Cost $one): float => abs($day->diffInDays($one->day)))->take(3) as $one) {
                    $all[$line->id][] = ['about' => 'cost', 'id' => $one->id, 'title' => $one->what, 'text' => "{$one->area->name}, {$one->day->isoFormat('D MMM')}, by {$one->by_name}"];
                }
                foreach ($runs->where('net', $cents)->take(2) as $one) {
                    $all[$line->id][] = ['about' => 'run', 'id' => $one->id, 'title' => $one->name, 'text' => "{$one->farmers} farmers"];
                }
            } else {
                foreach ($incomes->where('cents', $cents)->filter(fn (Income $one): bool => $near($one->day))->take(3) as $one) {
                    $all[$line->id][] = ['about' => 'income', 'id' => $one->id, 'title' => "{$one->who}: {$one->what}", 'text' => $one->day->isoFormat('D MMM')];
                }
            }
            foreach ($moves->where('cents', $cents)->where($line->cents < 0 ? 'from_pot' : 'to_pot', $account->pot)->take(2) as $one) {
                $all[$line->id][] = ['about' => 'move', 'id' => $one->id, 'title' => Pots::ALL[$one->from_pot].' to '.strtolower(Pots::ALL[$one->to_pot]), 'text' => $one->reason];
            }
        }

        return $all;
    }

    /** A person, or our number, says what a line is. Pot and amount must fit, always. */
    public function match(?User $by, string $lineId, string $about, string $id): void
    {
        DB::transaction(function () use ($by, $lineId, $about, $id): void {
            [$line, $account] = $this->lock($lineId);
            $cents = abs((int) $line->cents);
            $out = $line->cents < 0;
            $day = Carbon::parse($line->day);
            $fits = fn (bool $good) => $good || throw new Wrong('This does not fit any more. Look again.');
            $book = ['cents' => $cents, 'about' => 'line', 'id' => $line->id, 'by' => $by->name ?? 'The number'];
            if ($about === 'cost') {
                $one = Cost::with('area')->whereKey($id)->lockForUpdate()->firstOrFail();
                $fits($out && $one->state === 'agreed' && $one->banked_on === null && $one->pot === $account->pot && $one->cents === $cents);
                $one->update(['banked_on' => $line->day]);
                $this->book->write($one->area, $day, [...$book, 'debit' => "{$one->pot}.owed", 'credit' => "{$one->pot}.bank", 'text' => "{$one->number} {$one->what}"]);
            } elseif ($about === 'income') {
                $one = Income::with('area')->whereKey($id)->lockForUpdate()->firstOrFail();
                $fits(! $out && $one->state === 'open' && $one->pot === $account->pot && $one->cents === $cents);
                $one->update(['state' => 'paid', 'banked_on' => $line->day]);
                $this->book->write($one->area, $day, [...$book, 'debit' => "{$one->pot}.bank", 'credit' => "{$one->pot}.due", 'text' => "{$one->number} {$one->who}"]);
            } elseif ($about === 'move') {
                $one = Move::whereKey($id)->lockForUpdate()->firstOrFail();
                $fits($one->state === 'agreed' && $one->cents === $cents && ($out ? $one->from_pot === $account->pot && $one->out_on === null : $one->to_pot === $account->pot && $one->in_on === null));
                $one->update([$out ? 'out_on' : 'in_on' => $line->day]);
                $this->book->write(Area::nation(), $day, [...$book, 'debit' => $account->pot.($out ? '.moved' : '.bank'), 'credit' => $account->pot.($out ? '.bank' : '.moved'), 'text' => $one->reason]);
            } else {
                $one = Run::whereKey($id)->firstOrFail();
                $fits($out && $account->pot === Pots::FARMERS && $one->how === 'service' && $one->state === 'done' && $one->net === $cents && ! DB::table('bank_lines')->where('about', 'run')->where('about_id', $one->id)->exists());
            }
            $this->done([$line->id], $about, $by->name ?? 'The number', $id);
            $by !== null && $this->history->record('bank.matched', 'bank', $account->id, $account->name, after: ['rand' => round($line->cents / 100, 2), 'what' => $about, 'day' => $line->day], actor: $by);
        });
    }

    /** Fees of the bank. They never come out of the money of farmers: then the company puts them back. */
    public function fee(User $by, string $lineId): void
    {
        DB::transaction(function () use ($by, $lineId): void {
            [$line, $account] = $this->lock($lineId);
            if ($line->cents >= 0) {
                throw new Wrong('A fee goes out, and this came in.');
            }
            $to = match ($account->pot) {
                Pots::FARMERS => 'farmers.putback', Pots::COSTS => 'costs.spent', default => "{$account->pot}.fees"
            };
            $this->book->write(Area::nation(), Carbon::parse($line->day), ['debit' => $to, 'credit' => "{$account->pot}.bank", 'kind' => $to === 'costs.spent' ? 'bank' : '', 'cents' => -(int) $line->cents, 'about' => 'line', 'id' => $line->id, 'text' => $line->text, 'by' => $by->name]);
            $this->done([$line->id], 'fee', $by->name, $line->id);
            $this->history->record('bank.fee', 'bank', $account->id, $account->name, after: ['rand' => round($line->cents / 100, 2), 'day' => $line->day], actor: $by);
        });
    }

    /** What the company owes the pot of the farmers comes in. */
    public function putBack(User $by, string $lineId): void
    {
        DB::transaction(function () use ($by, $lineId): void {
            [$line, $account] = $this->lock($lineId);
            if ($line->cents <= 0 || $account->pot !== Pots::FARMERS || ($this->book->balances()['farmers.putback'] ?? 0) < $line->cents) {
                throw new Wrong('Nothing of this amount must be put back.');
            }
            $this->book->write(Area::nation(), Carbon::parse($line->day), ['debit' => 'farmers.bank', 'credit' => 'farmers.putback', 'cents' => (int) $line->cents, 'about' => 'line', 'id' => $line->id, 'text' => 'Bank fees put back', 'by' => $by->name]);
            $this->done([$line->id], 'putback', $by->name, $line->id);
            $this->history->record('bank.putback', 'bank', $account->id, $account->name, after: ['rand' => round($line->cents / 100, 2)], actor: $by);
        });
    }

    /** @param array{kind: string, who: string, what: string} $data Somebody paid, and nobody wrote it down before. */
    public function income(User $by, string $lineId, array $data): void
    {
        DB::transaction(function () use ($by, $lineId, $data): void {
            [$line, $account] = $this->lock($lineId);
            if ($line->cents <= 0 || Pots::INCOMES[$data['kind']][1] !== $account->pot) {
                throw new Wrong('This kind of money does not belong into this pot.');
            }
            $one = $this->incomes->write($by, Area::nation(), [...$data, 'cents' => (int) $line->cents, 'day' => $line->day]);
            $this->match($by, $line->id, 'income', $one->id);
        });
    }

    /** It was not that. The line is open again, and the book gets a second line. */
    public function loosen(User $by, string $lineId): void
    {
        DB::transaction(function () use ($by, $lineId): void {
            [$line, $account] = $this->lock($lineId, 'done');
            if (in_array($line->about, ['payment', 'run'], true)) {
                throw new Wrong('This came by our own number. It stays.');
            }
            $this->book->undo('line', $line->id, 'It was something else', $by->name);
            match ($line->about) {
                'cost' => Cost::whereKey($line->about_id)->update(['banked_on' => null]),
                'income' => Income::whereKey($line->about_id)->update(['state' => 'open', 'banked_on' => null]),
                'move' => Move::whereKey($line->about_id)->update([$line->cents < 0 ? 'out_on' : 'in_on' => null]),
                default => null,
            };
            DB::table('bank_lines')->where('id', $line->id)->where('day', $line->day)->update(['state' => 'open', 'about' => null, 'about_id' => null, 'by_name' => null, 'done_at' => null, 'updated_at' => now()]);
            $this->history->record('bank.loosened', 'bank', $account->id, $account->name, after: ['rand' => round($line->cents / 100, 2), 'day' => $line->day], actor: $by);
        });
    }

    public function note(User $by, string $lineId, string $note): void
    {
        DB::transaction(function () use ($by, $lineId, $note): void {
            [$line, $account] = $this->lock($lineId);
            DB::table('bank_lines')->where('id', $line->id)->where('day', $line->day)->update(['note' => "{$note} ({$by->name})", 'updated_at' => now()]);
            $this->history->record('bank.note', 'bank', $account->id, $account->name, after: ['note' => $note, 'day' => $line->day], actor: $by);
        });
    }

    /** @return array{\stdClass, BankAccount} */
    private function lock(string $id, string $state = 'open'): array
    {
        $line = DB::table('bank_lines')->where('id', $id)->lockForUpdate()->first();
        if ($line === null || $line->state !== $state) {
            throw new Wrong('Somebody did this already.');
        }

        return [$line, BankAccount::findOrFail($line->account_id)];
    }
}
