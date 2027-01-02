<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\Access;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** "Ten kilos were rotten." The buyer says it with a photo, and the market manager answers. */
class Claims
{
    /** So many hours after the hand-over. Later nobody can know whose fault it is. */
    public const HOURS = 48;

    public function __construct(private readonly Bills $bills, private readonly History $history, private readonly Access $access) {}

    /** @param array{line: string, amount: int, words: string} $data */
    public function ask(User $by, Order $order, array $data, ?string $photo): Claim
    {
        return DB::transaction(function () use ($by, $order, $data, $photo): Claim {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $line = $order->lines()->findOrFail($data['line']);
            $before = (int) Claim::query()->where('line_id', $line->id)->where('state', '!=', 'refused')->sum('amount');
            match (true) {
                $order->state !== 'done' || $order->done_at === null || $order->done_at->lt(now()->subHours(self::HOURS)) => throw new Wrong('You can say this until two days after the food came. Call us.'),
                $data['amount'] > (int) $line->got - $before => throw new Wrong('You did not get so much.'),
                default => null,
            };
            $claim = Claim::create(['order_id' => $order->id, 'line_id' => $line->id, 'buyer_id' => $order->buyer_id, 'amount' => $data['amount'], 'cents' => $data['amount'] * $line->price, 'words' => trim($data['words']), 'photo_path' => $photo, 'by_id' => $by->id, 'by_name' => $by->name]);
            $this->history->record('claim.asked', 'order', $order->id, $order->number, after: ['what' => $line->name, 'amount' => $data['amount']], actor: $by);

            return $claim;
        });
    }

    public function decide(User $by, Claim $claim, bool $yes, ?string $answer): void
    {
        DB::transaction(function () use ($by, $claim, $yes, $answer): void {
            $claim = Claim::with(['order', 'line.picks.from', 'buyer'])->whereKey($claim->id)->lockForUpdate()->firstOrFail();
            match (true) {
                $claim->state !== 'asks' => throw new Wrong('Somebody decided already.'),
                $claim->by_id === $by->id || $claim->buyer->people()->whereKey($by->id)->exists() || ! $this->access->may($by, 'market.write') => throw new Wrong('Another person decides about this.'),
                default => null,
            };
            $claim->update(['state' => $yes ? 'agreed' : 'refused', 'answer' => $answer, 'decided_by' => $by->name]);
            if ($yes) {
                $this->bills->less($by, $claim->order, $claim->cents, "{$claim->amount} {$claim->line->unit} {$claim->line->name} not good");
                $this->sums($claim);
            }
            $this->history->record($yes ? 'claim.agreed' : 'claim.refused', 'order', $claim->order_id, $claim->order->number, after: ['rand' => round($claim->cents / 100, 2)], reason: $answer, actor: $by);
        });
    }

    /** It counts against the wards that it came from. */
    private function sums(Claim $claim): void
    {
        $left = $claim->amount;
        foreach ($claim->line->picks as $one) {
            $some = min($left, (int) $one->got);
            $left -= $some;
            Sums::add($one->from->area_id, $one->from->area_path, $one->from->product, ['sold' => -$some, 'refused' => $some, 'cents' => -$some * $claim->line->price, 'cost' => -$some * $one->from->cost]);
        }
    }

    public function photo(Claim $claim): ?string
    {
        return $claim->photo_path !== null && Storage::exists($claim->photo_path) ? $claim->photo_path : null;
    }
}
