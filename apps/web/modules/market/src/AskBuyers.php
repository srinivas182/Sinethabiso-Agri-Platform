<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\Field\Asks;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Phone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Somebody wants to buy from us. */
class AskBuyers implements Asks
{
    public function __construct(private readonly Joining $joining, private readonly Access $access) {}

    public function count(User $me): int
    {
        return $this->access->may($me, 'market.write') ? DB::query()->fromSub(DB::table('buyers')->where('state', 'asks')->select('id')->limit(100), 'x')->count() : 0;
    }

    public function waiting(User $me, int $most): array
    {
        if (! $this->access->may($me, 'market.write')) {
            return [];
        }
        $all = Buyer::query()->where('state', 'asks')->with('area')->orderBy('created_at')->limit($most)->get();
        $same = DB::table('buyers')->whereIn(DB::raw('lower(name)'), $all->map(fn (Buyer $one): string => mb_strtolower($one->name)))->whereIn('state', ['open', 'stopped'])->selectRaw('lower(name) AS called')->pluck('called', 'called');

        return array_values($all->map(fn (Buyer $one): array => [
            'id' => $one->id, 'picture' => Buyer::KINDS[$one->kind][2] ?? 'shop', 'title' => "{$one->name} wants to buy", 'text' => (Buyer::KINDS[$one->kind][0] ?? 'Buyer').", {$one->address}, {$one->area->name}. Phone ".Phone::hidden((string) $one->phone).', checked by SMS', 'cents' => null, 'at' => $one->created_at->toIso8601String(),
            'good' => $one->charity === null ? 'After your yes, somebody else agrees to a limit of '.Orders::rand(Joining::START).'.' : "Number in the public register: {$one->charity}. Look there first.",
            'warn' => isset($same[mb_strtolower($one->name)]) ? 'There is a buyer with this name already.' : null,
        ])->all());
    }

    public function decide(User $me, string $id, bool $yes, ?string $code, ?string $why): string
    {
        $this->joining->decide($me, (Str::isUuid($id) ? Buyer::find($id) : null) ?? throw new Wrong('This is not there any more.'), $yes, $why);

        return $yes ? 'Welcome. Now somebody agrees to the limit' : 'This buyer cannot order';
    }

    public function late(Carbon $before): iterable
    {
        $n = DB::table('buyers')->where('state', 'asks')->where('created_at', '<', $before)->count();
        if ($n > 0) {
            yield ['area' => Area::nation()->id, 'n' => $n, 'right' => 'market.write'];
        }
    }

    public function photo(User $me, string $id): ?string
    {
        return null;
    }
}
