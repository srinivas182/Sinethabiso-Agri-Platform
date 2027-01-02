<?php

namespace Modules\Approvals;

use App\Models\User;
use App\Platform\Field\Asks;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\StandIn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class AskStandIns implements Asks
{
    public function __construct(private readonly StandIns $stand, private readonly Access $access) {}

    /** @return Builder<StandIn> */
    private function query(User $me): Builder
    {
        // The widest area first: this right must be there for the nation.
        $may = array_any($this->access->where($me, 'people.manage'), fn (string $path): bool => $path === Area::nation()->path);

        return StandIn::query()->where('state', 'asks')->where('to_on', '>=', today()->toDateString())->where('away_id', '!=', $me->id)->where('person_id', '!=', $me->id)->when(! $may, fn (Builder $query) => $query->whereRaw('false'));
    }

    public function count(User $me): int
    {
        return $this->access->may($me, 'people.manage') ? $this->query($me)->count() : 0;
    }

    public function waiting(User $me, int $most): array
    {
        return array_values($this->query($me)->orderBy('created_at')->limit($most)->get()->map(fn (StandIn $one): array => [
            'id' => $one->id, 'picture' => 'pair', 'title' => "{$one->person_name} says yes for {$one->away_name}", 'text' => "{$one->from_on->isoFormat('D MMM')} to {$one->to_on->isoFormat('D MMM')}", 'at' => $one->created_at->toIso8601String(),
            'warn' => "In this time {$one->person_name} decides about payments.",
        ])->all());
    }

    public function decide(User $me, string $id, bool $yes, ?string $code, ?string $why): string
    {
        $this->stand->decide($me, (Str::isUuid($id) ? StandIn::find($id) : null) ?? throw new Wrong('This is not there any more.'), $yes, $why);

        return $yes ? 'Agreed' : 'The answer is no';
    }

    public function late(Carbon $before): iterable
    {
        $n = StandIn::query()->where('state', 'asks')->where('to_on', '>=', today()->toDateString())->where('created_at', '<', $before)->count();
        if ($n > 0) {
            yield ['area' => Area::nation()->id, 'n' => $n, 'right' => 'people.manage'];
        }
    }

    public function photo(User $me, string $id): ?string
    {
        return null;
    }
}
