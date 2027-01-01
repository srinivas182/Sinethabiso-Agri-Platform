<?php

namespace Modules\Budgets;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\Area;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Weighing\Weighing;

/** Money that comes in. Until the market works, a person writes it down. */
class Incomes
{
    public function __construct(private readonly History $history, private readonly Book $book) {}

    /** @param array{kind: string, who: string, what: string, cents: int, day: string} $data */
    public function write(User $by, Area $area, array $data): Income
    {
        return DB::transaction(function () use ($by, $area, $data): Income {
            $day = Carbon::parse($data['day'])->min(today());
            $pot = Pots::INCOMES[$data['kind']][1];
            $one = Income::create(['number' => 'S'.Weighing::newNumber($day), 'pot' => $pot, 'kind' => $data['kind'], 'who' => trim($data['who']), 'what' => trim($data['what']), 'cents' => $data['cents'], 'day' => $day, 'area_id' => $area->id, 'area_path' => $area->path, 'by_name' => $by->name]);
            // A grant is not ours. It is owed to what it is for.
            $this->book->write($area, $day, ['debit' => "{$pot}.due", 'credit' => $pot === 'income' ? 'income.sales' : 'duties.owed', 'kind' => $one->kind, 'cents' => $one->cents, 'about' => 'income', 'id' => $one->id, 'text' => "{$one->number} {$one->who}: {$one->what}", 'by' => $by->name]);
            $this->history->record('income.written', 'income', $one->id, $one->number, after: ['from' => $one->who, 'rand' => round($one->cents / 100, 2)], actor: $by);

            return $one;
        });
    }

    public function takeBack(User $by, Income $one, string $why): void
    {
        DB::transaction(function () use ($by, $one, $why): void {
            $one = Income::whereKey($one->id)->lockForUpdate()->firstOrFail();
            if ($one->state !== 'open') {
                throw new Wrong('The money of this came already.');
            }
            $this->book->undo('income', $one->id, "{$one->number} taken back: {$why}", $by->name);
            $one->update(['state' => 'gone']);
            $this->history->record('income.gone', 'income', $one->id, $one->number, reason: $why, actor: $by);
        });
    }
}
