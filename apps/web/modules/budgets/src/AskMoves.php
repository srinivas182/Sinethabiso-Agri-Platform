<?php

namespace Modules\Budgets;

use App\Models\User;
use App\Platform\Field\ApproverAsks;
use App\Platform\People\Votes;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AskMoves extends ApproverAsks
{
    protected function open(): Builder
    {
        return DB::table('pot_moves')->where('pot_moves.state', 'asks');
    }

    protected function asker(): string
    {
        return 'by_id';
    }

    protected function votes(): string
    {
        return 'move';
    }

    public function waiting(User $me, int $most): array
    {
        return array_values(Move::query()->whereIn('id', $this->query($me)->orderBy('created_at')->limit($most)->pluck('id'))->orderBy('created_at')->get()->map(fn (Move $one): array => [
            'id' => $one->id, 'picture' => 'bank', 'title' => Pots::ALL[$one->from_pot].' to '.strtolower(Pots::ALL[$one->to_pot]), 'text' => "{$one->reason}, by {$one->by_name}", 'cents' => $one->cents, 'at' => $one->created_at->toIso8601String(),
            'code' => true, 'first' => app(Votes::class)->first('move', $one->id),
        ])->all());
    }

    public function decide(User $me, string $id, bool $yes, ?string $code, ?string $why): string
    {
        $move = (Str::isUuid($id) ? Move::find($id) : null) ?? throw new Wrong('This is not there any more.');
        if (! app(Moves::class)->decide($me, $move, $yes, (string) $code, $why)) {
            return 'Your yes is written down. One more person is needed';
        }

        return $yes ? 'Agreed. Now the finance manager sends it at the bank' : 'The answer is no';
    }
}
