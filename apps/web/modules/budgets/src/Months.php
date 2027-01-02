<?php

namespace Modules\Budgets;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\Access;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** A month that is closed never changes. The database refuses it too. */
class Months
{
    public function __construct(private readonly History $history, private readonly Book $book, private readonly Access $access) {}

    /**
     * What must be done before a month can be closed.
     *
     * @return array{bank: int, costs: int, before: string|null}
     */
    public function open(Carbon $month): array
    {
        $from = $month->copy()->startOfMonth()->toDateString();
        $to = $month->copy()->endOfMonth()->toDateString();

        return [
            'bank' => DB::table('bank_lines')->where('state', 'open')->whereBetween('day', [$from, $to])->count(),
            'costs' => DB::table('costs')->where('state', 'asks')->whereBetween('day', [$from, $to])->count(),
            'before' => DB::table('book_sums')->where('month', '<', $from)->whereNotIn('month', DB::table('closed_months')->where('state', 'closed')->select('month'))->min('month'),
        ];
    }

    public function ask(User $by, Carbon $month): void
    {
        $month = $month->copy()->startOfMonth();
        if ($month->gte(today()->startOfMonth())) {
            throw new Wrong('This month is not over yet.');
        }
        $open = $this->open($month);
        match (true) {
            $open['before'] !== null => throw new Wrong('First close '.Carbon::parse($open['before'])->isoFormat('MMMM YYYY').'.'),
            $open['bank'] > 0 => throw new Wrong("{$open['bank']} lines of the bank are still open."),
            $open['costs'] > 0 => throw new Wrong("{$open['costs']} costs still wait for a yes."),
            default => null,
        };
        DB::transaction(function () use ($by, $month): void {
            if (DB::table('closed_months')->insertOrIgnore(['month' => $month->toDateString(), 'asked_by_id' => $by->id, 'asked_by' => $by->name, 'created_at' => now(), 'updated_at' => now()]) === 0) {
                throw new Wrong('Somebody asked already.');
            }
            $this->history->record('month.asked', 'month', $month->toDateString(), $month->isoFormat('MMMM YYYY'), actor: $by);
        });
    }

    public function decide(User $by, Carbon $month, bool $yes, ?string $why): void
    {
        DB::transaction(function () use ($by, $month, $yes, $why): void {
            // Nobody books while the month closes.
            DB::statement('LOCK TABLE bookings IN SHARE ROW EXCLUSIVE MODE');
            $row = DB::table('closed_months')->where('month', $month->toDateString())->lockForUpdate()->first();
            match (true) {
                $row === null || $row->state === 'closed' => throw new Wrong('Somebody decided already.'),
                $this->access->sameSide($by, $row->asked_by_id, 'payments.approve') => throw new Wrong('You asked for this. Another person closes the month.'),
                default => null,
            };
            if ($yes) {
                DB::table('closed_months')->where('month', $month->toDateString())->update(['state' => 'closed', 'closed_by' => $this->access->signature($by, 'payments.approve'), 'closed_at' => now(), 'sums' => json_encode($this->book->balances(until: $month)), 'updated_at' => now()]);
            } else {
                DB::table('closed_months')->where('month', $month->toDateString())->delete();
            }
            $this->history->record($yes ? 'month.closed' : 'month.kept', 'month', $month->toDateString(), $month->isoFormat('MMMM YYYY'), reason: $why, actor: $by);
        });
    }
}
