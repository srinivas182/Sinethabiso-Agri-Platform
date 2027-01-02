<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\Field\Asks;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A buyer says that food was not good. */
class AskClaims implements Asks
{
    public function __construct(private readonly Claims $claims, private readonly Access $access) {}

    public function count(User $me): int
    {
        return $this->access->may($me, 'market.write') ? DB::query()->fromSub(DB::table('market_claims')->where('state', 'asks')->select('id')->limit(100), 'x')->count() : 0;
    }

    public function waiting(User $me, int $most): array
    {
        if (! $this->access->may($me, 'market.write')) {
            return [];
        }
        $all = Claim::query()->where('state', 'asks')->with(['order', 'line', 'buyer'])->orderBy('created_at')->limit($most)->get();
        $often = DB::table('market_claims')->whereIn('buyer_id', $all->pluck('buyer_id'))->where('created_at', '>', now()->subDays(60))->groupBy('buyer_id')->selectRaw('buyer_id, count(*) AS n')->pluck('n', 'buyer_id');

        return array_values($all->map(fn (Claim $one): array => [
            'id' => $one->id, 'picture' => $one->line->picture, 'title' => "{$one->amount} {$one->line->unit} {$one->line->name} not good", 'text' => "{$one->buyer->name}, order {$one->order->number}", 'cents' => $one->cents, 'at' => $one->created_at->toIso8601String(), 'good' => "\"{$one->words}\"",
            'warn' => $one->photo_path === null ? 'There is no photo.' : (($often[$one->buyer_id] ?? 0) >= 4 ? "This buyer said it {$often[$one->buyer_id]} times in two months." : null), 'photo' => $one->photo_path === null ? null : "/hq/market/claims/{$one->id}/photo",
        ])->all());
    }

    public function decide(User $me, string $id, bool $yes, ?string $code, ?string $why): string
    {
        $this->claims->decide($me, (Str::isUuid($id) ? Claim::find($id) : null) ?? throw new Wrong('This is not there any more.'), $yes, $why);

        return $yes ? 'The bill is smaller now' : 'The bill stays';
    }

    public function late(Carbon $before): iterable
    {
        $n = DB::table('market_claims')->where('state', 'asks')->where('created_at', '<', $before)->count();
        if ($n > 0) {
            yield ['area' => Area::nation()->id, 'n' => $n, 'right' => 'market.write'];
        }
    }

    public function photo(User $me, string $id): ?string
    {
        return $this->access->may($me, 'market.write') && Str::isUuid($id) ? Claim::query()->where('state', 'asks')->find($id)?->photo_path : null;
    }
}
