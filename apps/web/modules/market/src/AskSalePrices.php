<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\Field\ApproverAsks;
use App\Platform\Field\Produce;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Payments\Prices;

class AskSalePrices extends ApproverAsks
{
    protected function open(): Builder
    {
        return DB::table('market_prices')->where('market_prices.state', 'asks');
    }

    protected function asker(): string
    {
        return 'set_by_id';
    }

    public function count(User $me): int
    {
        return $this->query($me)->distinct()->count('product');
    }

    public function waiting(User $me, int $most): array
    {
        $farmers = app(Prices::class)->today();
        $all = [];
        foreach ($this->query($me)->orderBy('created_at')->orderBy('grade')->limit($most * 3)->get()->groupBy('product') as $product => $rows) {
            $known = app(Produce::class)->find((string) $product);
            $first = $rows->firstOrFail();
            $loss = $rows->contains(fn (object $one): bool => $one->cents <= ($farmers[$product][$one->grade] ?? 0));
            $all[] = [
                'id' => (string) $product, 'picture' => $known['picture'] ?? 'shop', 'title' => 'Buyers pay a new price for '.strtolower($known['name']['en'] ?? 'food'), 'text' => 'From '.Carbon::parse($first->from_on)->isoFormat('D MMMM').", by {$first->set_by}", 'at' => Carbon::parse($first->created_at)->toIso8601String(),
                'good' => $rows->map(fn (object $one): string => "Grade {$one->grade}: ".Orders::rand((int) $one->cents).(isset($farmers[$product][$one->grade]) ? ' (farmers get '.Orders::rand($farmers[$product][$one->grade]).')' : ''))->implode('. ').'.',
                'warn' => $loss ? 'Farmers get as much as buyers pay, or more.' : null,
            ];
        }

        return array_slice($all, 0, $most);
    }

    public function decide(User $me, string $id, bool $yes, ?string $code, ?string $why): string
    {
        app(SalePrices::class)->decide($me, $id, $yes, $why);

        return $yes ? 'The price is agreed' : 'The old price stays';
    }
}
