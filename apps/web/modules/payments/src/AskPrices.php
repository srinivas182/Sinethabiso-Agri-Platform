<?php

namespace Modules\Payments;

use App\Models\User;
use App\Platform\Field\ApproverAsks;
use App\Platform\Field\Produce;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** A new price has a line for each grade, and one yes for all of them. */
class AskPrices extends ApproverAsks
{
    protected function open(): Builder
    {
        return DB::table('prices')->where('prices.state', 'asks');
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
        $now = app(Prices::class)->today();
        $all = [];
        foreach ($this->query($me)->orderBy('created_at')->orderBy('grade')->limit($most * 3)->get()->groupBy('product') as $product => $rows) {
            $known = app(Produce::class)->find((string) $product);
            $first = $rows->sole(fn (object $one): bool => $one->grade === $rows->min('grade'));
            $up = 0;
            foreach ($rows as $one) {
                $was = $now[$product][$one->grade] ?? null;
                $up = $was === null ? $up : max($up, (int) round(abs($one->cents - $was) * 100 / max(1, $was)));
            }
            $all[] = [
                'id' => (string) $product, 'picture' => $known['picture'] ?? 'money', 'title' => 'New price for '.strtolower($known['name']['en'] ?? 'food'), 'text' => 'From '.Carbon::parse($first->from_on)->isoFormat('D MMMM').", by {$first->set_by}", 'at' => Carbon::parse($first->created_at)->toIso8601String(),
                'good' => $rows->map(function (object $one) use ($now, $product): string {
                    $was = $now[$product][$one->grade] ?? null;

                    return "Grade {$one->grade}: ".Warnings::rand($one->cents).($was === null ? '' : ' (now '.Warnings::rand($was).')');
                })->implode('. ').'.',
                'warn' => $up >= 30 ? "This changes the price by {$up} of 100." : null,
            ];
        }

        return array_slice($all, 0, $most);
    }

    public function decide(User $me, string $id, bool $yes, ?string $code, ?string $why): string
    {
        app(Prices::class)->decide($me, $id, $yes, $why);

        return $yes ? 'The price is agreed' : 'The old price stays';
    }
}
