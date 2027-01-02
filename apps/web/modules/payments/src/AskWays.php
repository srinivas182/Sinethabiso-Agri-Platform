<?php

namespace Modules\Payments;

use App\Models\User;
use App\Platform\Field\Asks;
use App\Platform\People\Nearest;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Where the money of a farmer goes. The nearest manager looks, because this person knows the family. */
class AskWays implements Asks
{
    public function __construct(private readonly Ways $ways, private readonly Nearest $nearest) {}

    private function query(User $me): Builder
    {
        return $this->nearest->to(DB::table('pay_ways')->where('pay_ways.state', 'asks'), $me, 'jobs.give', 'pay_ways', 'asked_by_id');
    }

    public function count(User $me): int
    {
        return DB::query()->fromSub($this->query($me)->select('pay_ways.id')->limit(100), 'x')->count();
    }

    public function waiting(User $me, int $most): array
    {
        $all = PayWay::query()->with('farmer.area')->whereIn('id', $this->query($me)->orderBy('created_at')->limit($most)->pluck('id'))->orderBy('created_at')->get();
        $shared = DB::table('pay_ways')->whereIn('hash', $all->pluck('hash'))->whereIn('state', ['asks', 'agreed'])->groupBy('hash')->selectRaw('hash, count(distinct farmer_id) AS n')->pluck('n', 'hash');
        $before = PayWay::query()->whereIn('farmer_id', $all->pluck('farmer_id'))->where('state', 'agreed')->orderBy('created_at')->get(['farmer_id', 'last'])->keyBy('farmer_id');

        return array_values($all->map(function (PayWay $one) use ($shared, $before, $me): array {
            $others = (int) ($shared[$one->hash] ?? 1) - 1;
            $old = $before[$one->farmer_id] ?? null;
            $name = ['bank' => Ways::BANKS[$one->details['bank'] ?? ''][0] ?? 'Bank', 'shap' => 'PayShap', 'cash' => 'Cash by phone'][$one->kind];

            return [
                'id' => $one->id, 'picture' => 'bank', 'title' => "Money of {$one->farmer->name}", 'text' => "{$one->farmer->area->name}, asked by {$one->asked_by}", 'at' => $one->created_at->toIso8601String(),
                'good' => "{$name}, ends with {$one->last}.".($old === null ? ' It is the first one.' : " Until now: ends with {$old->last}."),
                'warn' => $others + 1 >= Ways::SHARED ? "{$others} other farmers have the same one. Ask why." : null, 'own' => $one->farmer->user_id === $me->id,
            ];
        })->reject(fn (array $one): bool => $one['own'])->map(fn (array $one): array => array_diff_key($one, ['own' => 1]))->all());
    }

    public function decide(User $me, string $id, bool $yes, ?string $code, ?string $why): string
    {
        $way = (Str::isUuid($id) ? PayWay::with('farmer.area')->find($id) : null) ?? throw new Wrong('This is not there any more.');
        if ($way->state === 'asks' && ! $this->ways->mayDecide($me, $way)) {
            throw new Wrong('Another person decides about this.');
        }
        $this->ways->decide($me, $way, $yes, $why);
        CountMoney::dispatch($way->area_id);

        return $yes ? 'Agreed' : 'The old one stays';
    }

    public function late(Carbon $before): iterable
    {
        foreach (DB::table('pay_ways')->where('state', 'asks')->where('created_at', '<', $before)->groupBy('area_id')->selectRaw('area_id, count(*) AS n')->get() as $one) {
            yield ['area' => $one->area_id, 'n' => (int) $one->n, 'right' => 'jobs.give'];
        }
    }

    public function photo(User $me, string $id): ?string
    {
        return null;
    }
}
