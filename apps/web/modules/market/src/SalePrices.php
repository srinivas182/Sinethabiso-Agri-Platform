<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\Field\Produce;
use App\Platform\History\History;
use App\Platform\People\Access;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What buyers pay. The market manager writes it, and the payment approver agrees. */
class SalePrices
{
    public function __construct(private readonly History $history, private readonly Produce $produce, private readonly Access $access) {}

    /** @return array<string, array<string, int>> Product => grade => cents for one */
    public function today(): array
    {
        $all = [];
        foreach (DB::select("SELECT DISTINCT ON (product, grade) product, grade, cents FROM market_prices WHERE state = 'agreed' AND from_on <= ? ORDER BY product, grade, from_on DESC, agreed_at DESC", [today()->toDateString()]) as $one) {
            $all[$one->product][$one->grade] = (int) $one->cents;
        }

        return $all;
    }

    /**
     * With what goes off, because it must be eaten soon.
     *
     * @param  array<string, array<string, int>>|null  $now  The prices of today, when many are asked for
     */
    public function one(string $product, string $grade, int $off = 0, ?array $now = null): ?int
    {
        $cents = ($now ?? $this->today())[$product][$grade] ?? null;

        return $cents === null ? null : max(1, (int) round($cents * (100 - $off) / 100));
    }

    /** @param array<string, int> $cents By grade */
    public function ask(User $by, string $product, array $cents, Carbon $from): void
    {
        $known = $this->produce->find($product) ?? throw new Wrong('This is not on the list any more. Choose again.');
        if (($cents['A'] ?? 0) < ($cents['B'] ?? 0) || ($cents['B'] ?? 0) < ($cents['C'] ?? 0)) {
            throw new Wrong('A better grade cannot cost less.');
        }
        DB::transaction(function () use ($by, $product, $cents, $from, $known): void {
            SalePrice::query()->where('product', $product)->where('state', 'asks')->update(['state' => 'refused', 'why' => 'A newer one was written']);
            foreach ($cents as $grade => $one) {
                SalePrice::create(['product' => $product, 'grade' => $grade, 'cents' => $one, 'from_on' => $from->max(today()), 'set_by_id' => $by->id, 'set_by' => $by->name]);
            }
            $this->history->record('sale-price.asked', 'price', $product, $known['name']['en'], after: [...$cents, 'from' => $from->toDateString()], actor: $by);
        });
    }

    public function decide(User $by, string $product, bool $yes, ?string $why): void
    {
        DB::transaction(function () use ($by, $product, $yes, $why): void {
            $rows = SalePrice::query()->where('product', $product)->where('state', 'asks')->lockForUpdate()->get();
            $first = $rows->first() ?? throw new Wrong('Somebody decided already.');
            if ($this->access->sameSide($by, $first->set_by_id, 'payments.approve')) {
                throw new Wrong('You wrote this price. Another person agrees to it.');
            }
            SalePrice::query()->whereKey($rows->modelKeys())->update(['state' => $yes ? 'agreed' : 'refused', 'from_on' => $first->from_on->max(today()), 'agreed_by' => $this->access->signature($by, 'payments.approve'), 'agreed_at' => now(), 'why' => $yes ? null : $why]);
            $this->history->record($yes ? 'sale-price.agreed' : 'sale-price.refused', 'price', $product, $this->produce->find($product)['name']['en'] ?? $product, reason: $why, actor: $by);
        });
    }
}
