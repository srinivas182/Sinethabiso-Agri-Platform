<?php

namespace Modules\Budgets;

use App\Models\User;
use App\Platform\Field\Asks;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Nearest;
use App\Platform\People\Votes;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Costs that wait for a yes: the small ones for the nearest manager, the big ones for the payment approver. */
class AskCosts implements Asks
{
    public function __construct(private readonly Costs $costs, private readonly Budgets $budgets, private readonly Access $access, private readonly Nearest $nearest, private readonly Votes $votes) {}

    private function query(User $me): Builder
    {
        $big = $this->access->may($me, 'payments.approve');

        return DB::table('costs')->where('costs.state', 'asks')->where(fn (Builder $query) => $query
            ->where(fn (Builder $one) => $this->nearest->to($one->where('big', false), $me, 'costs.agree', 'costs', 'by_id'))
            ->when($big, fn (Builder $one) => $one->orWhere(fn (Builder $two) => $two->where('big', true)->whereNotIn('by_id', $this->nearest->sides($me, 'payments.approve'))
                ->whereNotExists(fn (Builder $vote) => $vote->from('yes_votes')->where('kind', 'cost')->whereRaw('subject_id = costs.id::text')->where(fn (Builder $who) => $who->where('user_id', $me->id)->orWhereIn('seat_id', $this->access->seats($me, 'payments.approve')))))));
    }

    public function count(User $me): int
    {
        return DB::query()->fromSub($this->query($me)->select('costs.id')->limit(100), 'x')->count();
    }

    public function waiting(User $me, int $most): array
    {
        $all = Cost::query()->with('area')->whereIn('id', $this->query($me)->orderBy('created_at')->limit($most)->pluck('id'))->orderBy('created_at')->get();
        $left = $this->budgets->leftFor(array_values($all->map(fn (Cost $one): array => [$one->area_path, $one->kind, $one->day->toDateString()])->all()));

        return array_values($all->values()->map(function (Cost $one, int $n) use ($left): array {
            $after = ($left[$n]['left'] ?? null) === null ? null : $left[$n]['left'] - $one->cents;

            return [
                'id' => $one->id, 'picture' => Pots::KINDS[$one->kind][1] ?? 'receipt', 'title' => $one->what, 'text' => "{$one->area->name}, {$one->day->isoFormat('D MMM')}, by {$one->by_name}", 'cents' => $one->cents, 'at' => $one->created_at->toIso8601String(),
                'warn' => $one->photo_path === null ? 'There is no photo of a receipt.' : ($after !== null && $after < 0 ? 'This is more than the budget has left.' : null),
                'good' => $after !== null && $after >= 0 ? 'The budget is enough.' : null, 'photo' => $one->photo_path === null ? null : "/hq/costs/{$one->id}/photo", 'first' => $one->big ? $this->votes->first('cost', $one->id) : null,
            ];
        })->all());
    }

    public function decide(User $me, string $id, bool $yes, ?string $code, ?string $why): string
    {
        $cost = (Str::isUuid($id) ? Cost::find($id) : null) ?? throw new Wrong('This is not there any more.');
        if (! $this->costs->decide($me, $cost, $yes, $why)) {
            return 'Your yes is written down. One more person is needed';
        }

        return $yes ? 'Agreed' : 'The answer is no';
    }

    public function late(Carbon $before): iterable
    {
        foreach (DB::table('costs')->where('state', 'asks')->where('big', false)->where('created_at', '<', $before)->groupBy('area_id')->selectRaw('area_id, count(*) AS n')->get() as $one) {
            yield ['area' => $one->area_id, 'n' => (int) $one->n, 'right' => 'costs.agree'];
        }
        $big = DB::table('costs')->where('state', 'asks')->where('big', true)->where('created_at', '<', $before)->count();
        if ($big > 0) {
            yield ['area' => Area::nation()->id, 'n' => $big, 'right' => 'payments.approve'];
        }
    }

    public function photo(User $me, string $id): ?string
    {
        return Str::isUuid($id) && $this->query($me)->where('costs.id', $id)->exists() ? Cost::find($id)?->photo_path : null;
    }
}
