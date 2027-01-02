<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\Field\ApproverAsks;
use App\Platform\Field\Produce;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Payments\Prices;

/** The price of a contract for months. */
class AskContracts extends ApproverAsks
{
    protected function open(): Builder
    {
        return DB::table('market_contracts')->where('market_contracts.state', 'asks');
    }

    protected function asker(): string
    {
        return 'set_by_id';
    }

    public function waiting(User $me, int $most): array
    {
        $names = array_column(app(Produce::class)->all(), null, 'key');
        $farm = app(Prices::class)->today();
        $all = Contract::query()->with('buyer')->whereIn('id', $this->query($me)->orderBy('set_at')->limit($most)->pluck('id'))->orderBy('set_at')->get();

        return array_values($all->map(function (Contract $one) use ($names, $farm): array {
            $unit = $names[$one->product]['unit'] ?? 'kg';
            $short = collect(app(Contracts::class)->outlook($one->product, $one->from_on, $one->to_on, $one))->filter(fn (array $week): bool => $week['week'] > today()->toDateString() && $one->amount > $week['comes'] - $week['promised'])->count();
            $gets = $farm[$one->product][$one->grade] ?? null;

            return [
                'id' => $one->id, 'picture' => $names[$one->product]['picture'] ?? 'crate', 'title' => "{$one->amount} {$unit} ".strtolower($names[$one->product]['name']['en'] ?? 'food')." each week for {$one->buyer->name}", 'text' => $one->from_on->isoFormat('D MMM').' to '.$one->to_on->isoFormat('D MMM YYYY').", by {$one->set_by}",
                'cents' => $one->times() * $one->amount * (int) $one->cents, 'at' => ($one->set_at ?? now())->toIso8601String(), 'good' => Orders::rand((int) $one->cents).' for one'.($gets === null ? '' : ', the farmer gets '.Orders::rand($gets)),
                'warn' => $gets !== null && $gets >= $one->cents ? 'Farmers get as much as the buyer pays, or more.' : ($short > 0 ? "In {$short} weeks less grows than we promise." : null),
            ];
        })->all());
    }

    public function decide(User $me, string $id, bool $yes, ?string $code, ?string $why): string
    {
        app(Contracts::class)->decide($me, (Str::isUuid($id) ? Contract::find($id) : null) ?? throw new Wrong('This is not there any more.'), $yes, $why);

        return $yes ? 'Now the buyer says yes or no' : 'The market thinks again';
    }
}
