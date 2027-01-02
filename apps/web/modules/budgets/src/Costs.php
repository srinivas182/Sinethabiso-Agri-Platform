<?php

namespace Modules\Budgets;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Votes;
use App\Platform\Settings\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Weighing\Weighing;

/** What the programme spends. Small things with a photo go by themselves, everything else needs a second person. */
class Costs
{
    public function __construct(private readonly History $history, private readonly Settings $settings, private readonly Access $access, private readonly Book $book, private readonly Budgets $budgets, private readonly Votes $votes) {}

    /** Up to so many cents on one day a person needs nobody, with a photo and inside the budget. */
    public function alone(): int
    {
        return (int) $this->settings->get('costs.alone', 50000);
    }

    /** From so many cents on the payment approver decides, and not the manager of the area. */
    public function big(): int
    {
        return (int) $this->settings->get('costs.big', 1000000);
    }

    /** @param array{kind: string, what: string, cents: int, day: string, paid: string, pot?: string, id?: string|null} $data */
    public function write(User $by, Area $area, array $data, ?string $photo = null): Cost
    {
        return DB::transaction(function () use ($by, $area, $data, $photo): Cost {
            $day = Carbon::parse($data['day'])->min(today());
            $cost = Cost::create([
                ...(isset($data['id']) ? ['id' => $data['id']] : []), 'number' => 'C'.Weighing::newNumber($day), 'pot' => $data['pot'] ?? 'costs', 'kind' => $data['kind'], 'what' => trim($data['what']), 'cents' => $data['cents'], 'day' => $day,
                'area_id' => $area->id, 'area_path' => $area->path, 'paid' => $data['paid'], 'photo_path' => $photo, 'big' => $data['cents'] >= $this->big() || ($data['pot'] ?? 'costs') === 'duties', 'by_id' => $by->id, 'by_name' => $by->name,
            ]);
            $this->history->record('cost.written', 'cost', $cost->id, $cost->number, after: ['what' => $cost->what, 'rand' => round($cost->cents / 100, 2), 'area' => $area->name], actor: $by);
            $this->small($cost);

            return $cost;
        });
    }

    public function keepPhoto(Cost $cost, string $path): void
    {
        DB::transaction(function () use ($cost, $path): void {
            $cost = $this->lock($cost);
            $old = $cost->photo_path;
            // What somebody agreed to already keeps the photo that this person saw.
            if ($cost->state !== 'asks') {
                Storage::delete($path);

                return;
            }
            $cost->update(['photo_path' => $path]);
            $old !== null && Storage::delete($old);
            $this->small($cost);
        });
    }

    /** A small thing with a receipt. Many small ones on one day are not small. */
    private function small(Cost $cost): void
    {
        if ($cost->photo_path === null || $cost->big || $cost->cents > $this->alone()) {
            return;
        }
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["costs:{$cost->by_id}"]);
        $sum = (int) Cost::query()->where('by_id', $cost->by_id)->where('day', $cost->day->toDateString())->where('state', 'agreed')->sum('cents');
        if ($sum + $cost->cents > $this->alone() || ($this->budgets->left($cost->area_path, $cost->kind, $cost->day)['left'] ?? PHP_INT_MAX) < $cost->cents) {
            return;
        }
        $this->agreed($cost, null);
    }

    private function agreed(Cost $cost, ?User $by): void
    {
        $cost->update(['state' => 'agreed', 'agreed_by' => $by === null ? null : $this->signature($by, $cost), 'agreed_at' => now()]);
        // Money for others is not our cost. It is written down when it leaves the bank.
        if ($cost->pot === 'costs') {
            $this->book->write($cost->area, $cost->day, ['debit' => 'costs.spent', 'credit' => 'costs.owed', 'kind' => $cost->kind, 'cents' => $cost->cents, 'about' => 'cost', 'id' => $cost->id, 'text' => "{$cost->number} {$cost->what}", 'by' => $by->name ?? $cost->by_name]);
        }
    }

    public function mayDecide(User $me, Cost $cost): bool
    {
        return $cost->state === 'asks' && $cost->by_id !== $me->id && (($this->access->may($me, 'payments.approve') && ! $this->access->sameSide($me, $cost->by_id, 'payments.approve'))
            || (! $cost->big && $this->access->may($me, 'costs.agree', $cost->area) && ! $this->access->sameSide($me, $cost->by_id, 'costs.agree', $cost->area)));
    }

    private function signature(User $by, Cost $cost): string
    {
        return ! $cost->big && $this->access->may($by, 'costs.agree', $cost->area) ? $this->access->signature($by, 'costs.agree', $cost->area) : $this->access->signature($by, 'payments.approve');
    }

    /** @return bool False when one more person is needed */
    public function decide(User $by, Cost $cost, bool $yes, ?string $why): bool
    {
        return DB::transaction(function () use ($by, $cost, $yes, $why): bool {
            $cost = $this->lock($cost);
            match (true) {
                $cost->state !== 'asks' => throw new Wrong('Somebody decided already.'),
                $cost->by_id === $by->id => throw new Wrong('You wrote this yourself. Another person looks at it.'),
                ! $this->mayDecide($by, $cost) => throw new Wrong($cost->big ? 'This is a big cost. The payment approver decides.' : 'Another person decides about this.'),
                default => null,
            };
            if ($yes && $cost->big && ! $this->votes->enough($by, 'cost', $cost->id, $cost->number, $cost->cents, 'payments.approve')) {
                return false;
            }
            $yes ? $this->agreed($cost, $by) : $cost->update(['state' => 'refused', 'why' => $why, 'agreed_by' => $this->signature($by, $cost), 'agreed_at' => now()]);
            $this->history->record($yes ? 'cost.agreed' : 'cost.refused', 'cost', $cost->id, $cost->number, after: ['what' => $cost->what, 'rand' => round($cost->cents / 100, 2), 'by' => $cost->agreed_by], reason: $why, actor: $by);

            return true;
        });
    }

    /** A mistake. What is in the book gets a second line, and the cost stays to be seen. */
    public function takeBack(User $by, Cost $cost, string $why): void
    {
        DB::transaction(function () use ($by, $cost, $why): void {
            $cost = $this->lock($cost);
            match (true) {
                $cost->banked_on !== null => throw new Wrong('The bank paid this already.'),
                ! in_array($cost->state, ['asks', 'agreed'], true) => throw new Wrong('This is gone already.'),
                $cost->state === 'agreed' && $cost->by_id === $by->id && ! $this->access->may($by, 'accounts.manage') => throw new Wrong('This is agreed. Ask the finance manager to take it back.'),
                default => null,
            };
            $cost->state === 'agreed' && $this->book->undo('cost', $cost->id, "{$cost->number} taken back: {$why}", $by->name);
            $cost->update(['state' => 'gone', 'why' => $why]);
            $this->history->record('cost.gone', 'cost', $cost->id, $cost->number, reason: $why, actor: $by);
        });
    }

    private function lock(Cost $cost): Cost
    {
        return Cost::with('area')->whereKey($cost->id)->lockForUpdate()->firstOrFail();
    }
}
