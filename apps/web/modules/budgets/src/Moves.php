<?php

namespace Modules\Budgets;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Votes;
use App\Platform\SignIn\SecondStep;
use Illuminate\Support\Facades\DB;

/** The only way from one pot into another one: a reason, a second person, and the six numbers. */
class Moves
{
    public function __construct(private readonly History $history, private readonly SecondStep $second, private readonly Access $access, private readonly Votes $votes) {}

    /** @param array{from: string, to: string, cents: int, reason: string} $data */
    public function ask(User $by, array $data): Move
    {
        if ($data['from'] === $data['to']) {
            throw new Wrong('Choose two different pots.');
        }
        // What belongs to farmers or to others never pays for the company.
        if (in_array($data['from'], [Pots::FARMERS, Pots::DUTIES], true) && $data['to'] !== Pots::FARMERS) {
            throw new Wrong($data['from'] === Pots::FARMERS ? 'Farmer money stays farmer money. It cannot go into another pot.' : 'Money for others can only go on to farmers.');
        }

        return DB::transaction(function () use ($by, $data): Move {
            $move = Move::create(['from_pot' => $data['from'], 'to_pot' => $data['to'], 'cents' => $data['cents'], 'reason' => trim($data['reason']), 'by_id' => $by->id, 'by_name' => $by->name]);
            $this->note('move.asked', $by, $move);

            return $move;
        });
    }

    /** @return bool False when one more person is needed */
    public function decide(User $by, Move $move, bool $yes, string $code, ?string $why): bool
    {
        if ($this->access->sameSide($by, $move->by_id, 'payments.approve')) {
            throw new Wrong('You asked for this. Another person agrees to it.');
        }
        if ($yes && ! $this->second->check($by, $code)) {
            throw new Wrong('This number is not right. Look at the app on your phone.');
        }

        return DB::transaction(function () use ($by, $move, $yes, $why): bool {
            $move = Move::whereKey($move->id)->lockForUpdate()->firstOrFail();
            if ($move->state !== 'asks') {
                throw new Wrong('Somebody decided already.');
            }
            if ($yes && ! $this->votes->enough($by, 'move', $move->id, 'Money between pots', $move->cents, 'payments.approve')) {
                return false;
            }
            // It is in the book when the bank shows it, on both accounts.
            $move->update(['state' => $yes ? 'agreed' : 'refused', 'agreed_by' => $this->access->signature($by, 'payments.approve')]);
            $this->note($yes ? 'move.agreed' : 'move.refused', $by, $move, $why);

            return true;
        });
    }

    private function note(string $action, User $by, Move $move, ?string $why = null): void
    {
        $this->history->record($action, 'move', $move->id, Pots::ALL[$move->from_pot].' to '.strtolower(Pots::ALL[$move->to_pot]), after: ['rand' => round($move->cents / 100, 2), 'because' => $move->reason], reason: $why, actor: $by);
    }
}
