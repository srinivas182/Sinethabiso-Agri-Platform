<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\Field\ApproverAsks;
use App\Platform\People\Area;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** How much a buyer may owe. */
class AskLimits extends ApproverAsks
{
    protected function open(): Builder
    {
        return DB::table('buyers')->whereNotNull('buyers.asks_cents');
    }

    protected function asker(): string
    {
        return 'asks_by_id';
    }

    public function waiting(User $me, int $most): array
    {
        $all = Buyer::query()->with('area')->whereIn('id', $this->query($me)->orderBy('asks_at')->limit($most)->pluck('id'))->orderBy('asks_at')->get();
        $late = DB::table('market_orders')->join('incomes', 'incomes.id', '=', 'market_orders.income_id')->whereIn('buyer_id', $all->modelKeys())->where('incomes.state', 'open')->where('pay_until', '<', today()->toDateString())->groupBy('buyer_id')->selectRaw('buyer_id, sum(incomes.cents) AS cents')->pluck('cents', 'buyer_id');

        return array_values($all->map(fn (Buyer $one): array => [
            'id' => $one->id, 'picture' => Buyer::KINDS[$one->kind][2] ?? 'shop', 'title' => "{$one->name} may owe us more", 'text' => "{$one->area->name}, by {$one->asks_by}", 'cents' => (int) $one->asks_cents, 'at' => ($one->asks_at ?? now())->toIso8601String(),
            'good' => $one->limit_cents === 0 ? 'Until now nothing.' : 'Until now '.Orders::rand($one->limit_cents).'.', 'warn' => isset($late[$one->id]) ? 'Bills of '.Orders::rand((int) $late[$one->id]).' are late.' : null,
        ])->all());
    }

    public function decide(User $me, string $id, bool $yes, ?string $code, ?string $why): string
    {
        app(Buyers::class)->decideLimit($me, (Str::isUuid($id) ? Buyer::find($id) : null) ?? throw new Wrong('This is not there any more.'), $yes, $why);

        return $yes ? 'Agreed' : 'The old limit stays';
    }

    public function late(Carbon $before): iterable
    {
        $n = $this->open()->where('asks_at', '<', $before)->count();
        if ($n > 0) {
            yield ['area' => Area::nation()->id, 'n' => $n, 'right' => 'payments.approve'];
        }
    }
}
