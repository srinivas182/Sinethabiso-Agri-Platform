<?php

namespace Modules\Payments;

use App\Models\User;
use App\Platform\Field\Produce;
use App\Platform\History\History;
use App\Platform\People\Access;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** One price for the whole nation, for each product and grade, from a day on. What was weighed before keeps its old price. */
class Prices
{
    /** @var array<string, array<string, list<array{from: string, cents: int}>>>|null The newest first */
    private ?array $all = null;

    public function __construct(private readonly History $history, private readonly Produce $produce, private readonly Access $access) {}

    public function on(string $product, string $grade, string $day): ?int
    {
        foreach ($this->all()[$product][$grade] ?? [] as $one) {
            if ($one['from'] <= $day) {
                return $one['cents'];
            }
        }

        return null;
    }

    /** @return array<string, array<string, int>> Product => grade => cents */
    public function today(): array
    {
        $today = today()->toDateString();
        $all = [];
        foreach ($this->all() as $product => $grades) {
            foreach (array_keys($grades) as $grade) {
                $cents = $this->on($product, $grade, $today);
                if ($cents !== null) {
                    $all[$product][$grade] = $cents;
                }
            }
        }

        return $all;
    }

    /** @return array<string, array<string, list<array{from: string, cents: int}>>> */
    private function all(): array
    {
        if ($this->all === null) {
            $this->all = [];
            foreach (Price::query()->where('state', 'agreed')->orderByDesc('from_on')->orderByDesc('agreed_at')->toBase()->get(['product', 'grade', 'from_on', 'cents']) as $one) {
                $this->all[$one->product][$one->grade][] = ['from' => $one->from_on, 'cents' => $one->cents];
            }
        }

        return $this->all;
    }

    /** @param array<string, int> $cents By grade */
    public function ask(User $by, string $product, array $cents, Carbon $from): void
    {
        $known = $this->produce->find($product) ?? throw new Wrong('This is not on the list any more. Choose again.');
        if (($cents['A'] ?? 0) < ($cents['B'] ?? 0) || ($cents['B'] ?? 0) < ($cents['C'] ?? 0)) {
            throw new Wrong('A better grade cannot cost less.');
        }
        foreach (array_keys($cents) as $grade) {
            // Who sold yesterday sold for the price of yesterday. Only a product that never had a price may start earlier.
            if ($from->lt(today()->addDay()) && isset($this->all()[$product][$grade])) {
                throw new Wrong('A new price starts tomorrow or later. What was weighed already keeps its price.');
            }
        }
        DB::transaction(function () use ($by, $product, $cents, $from, $known): void {
            Price::query()->where('product', $product)->where('state', 'asks')->update(['state' => 'refused', 'why' => 'A newer one was written']);
            foreach ($cents as $grade => $one) {
                Price::create(['product' => $product, 'grade' => $grade, 'cents' => $one, 'from_on' => $from, 'set_by_id' => $by->id, 'set_by' => $by->name]);
            }
            $this->history->record('price.asked', 'price', $product, $known['name']['en'], after: [...$cents, 'from' => $from->toDateString()], actor: $by);
        });
    }

    public function decide(User $by, string $product, bool $yes, ?string $why): void
    {
        DB::transaction(function () use ($by, $product, $yes, $why): void {
            $rows = Price::query()->where('product', $product)->where('state', 'asks')->lockForUpdate()->get();
            $first = $rows->first() ?? throw new Wrong('Somebody decided already.');
            if ($this->access->sameSide($by, $first->set_by_id, 'payments.approve')) {
                throw new Wrong('You wrote this price. Another person agrees to it.');
            }
            // It waited too long: then it starts today and never in the past.
            $from = $this->had($product) && $first->from_on->lt(today()) ? today() : $first->from_on;
            Price::query()->whereKey($rows->modelKeys())->update(['state' => $yes ? 'agreed' : 'refused', 'from_on' => $from, 'agreed_by' => $this->access->signature($by, 'payments.approve'), 'agreed_at' => now(), 'why' => $yes ? null : $why]);
            $this->history->record($yes ? 'price.agreed' : 'price.refused', 'price', $product, $this->produce->find($product)['name']['en'] ?? $product, reason: $why, actor: $by);
            $this->all = null;
        });
    }

    private function had(string $product): bool
    {
        return isset($this->all()[$product]);
    }
}
