<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\Area;
use Illuminate\Support\Facades\DB;
use Modules\Budgets\Book;
use Modules\Budgets\Income;
use Modules\Budgets\Incomes;

/** What was handed over becomes a bill. It stands in the accounts at once, and the bank statement fits by its number. */
class Bills
{
    public function __construct(private readonly Incomes $incomes, private readonly Book $book, private readonly History $history) {}

    public function write(User $by, Order $order): void
    {
        $due = (int) $order->lines()->sum(DB::raw('coalesce(got, 0) * price'));
        if ($due === 0) {
            $order->update(['due' => 0]);

            return;
        }
        $buyer = Buyer::whereKey($order->buyer_id)->lockForUpdate()->firstOrFail();
        $income = $this->incomes->write($by, Area::findOrFail($buyer->area_id), ['kind' => 'sale', 'who' => $buyer->name, 'what' => "Order {$order->number}", 'cents' => $due, 'day' => today()->toDateString()]);
        // What we owe this buyer from before is taken off now. The book has it already.
        $credit = min($buyer->credit_cents, $due);
        if ($credit > 0) {
            $buyer->decrement('credit_cents', $credit);
            $income->update($credit === $due ? ['cents' => 0, 'state' => 'paid'] : ['cents' => $due - $credit]);
        }
        $order->update(['due' => $due - $credit, 'income_id' => $income->id, 'pay_until' => today()->addDays($buyer->days)]);
    }

    /** Something was not good. An open bill gets smaller. When it is paid already, the next one does. */
    public function less(User $by, Order $order, int $cents, string $why): void
    {
        $income = Income::query()->with('area')->whereKey($order->income_id)->lockForUpdate()->firstOrFail();
        $this->book->write($income->area, today(), ['debit' => 'income.sales', 'credit' => 'income.due', 'kind' => 'sale', 'cents' => $cents, 'about' => 'income', 'id' => $income->id, 'text' => "{$income->number} less: {$why}", 'by' => $by->name]);
        $now = $income->state === 'open' ? min($income->cents, $cents) : 0;
        if ($now > 0) {
            $income->update(['cents' => $income->cents - $now, ...($income->cents === $now ? ['state' => 'paid'] : [])]);
            $order->update(['due' => $income->cents]);
        }
        if ($cents > $now) {
            Buyer::whereKey($order->buyer_id)->increment('credit_cents', $cents - $now);
        }
        $this->history->record('bill.less', 'order', $order->id, $order->number, after: ['rand' => round($cents / 100, 2)], reason: $why, actor: $by);
    }
}
