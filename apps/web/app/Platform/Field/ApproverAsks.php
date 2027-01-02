<?php

namespace App\Platform\Field;

use App\Models\User;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Nearest;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The same for everything about which the payment approver of the nation decides. */
abstract class ApproverAsks implements Asks
{
    protected const RIGHT = 'payments.approve';

    public function __construct(protected readonly Access $access, protected readonly Nearest $nearest) {}

    /** What waits, without looking at the person. */
    abstract protected function open(): Builder;

    /** The column with the person who asked. */
    abstract protected function asker(): string;

    /** The kind of the first of two yes, when two can be needed. */
    protected function votes(): ?string
    {
        return null;
    }

    protected function query(User $me): Builder
    {
        $query = $this->open();
        if (! $this->access->may($me, static::RIGHT)) {
            return $query->whereRaw('false');
        }
        $query->whereNotIn($this->asker(), $this->nearest->sides($me, static::RIGHT));
        $kind = $this->votes();

        return $kind === null ? $query : $query->whereNotExists(fn (Builder $vote) => $vote->from('yes_votes')->where('kind', $kind)->whereRaw("subject_id = {$query->from}.id::text")
            ->where(fn (Builder $seal) => $seal->where('seal', '')->when($kind === 'pay-run', fn (Builder $run) => $run->orWhereColumn('yes_votes.seal', 'pay_runs.seal')))
            ->where(fn (Builder $who) => $who->where('user_id', $me->id)->orWhereIn('seat_id', $this->access->seats($me, static::RIGHT))));
    }

    public function count(User $me): int
    {
        return DB::query()->fromSub($this->query($me)->selectRaw('1 AS n')->limit(100), 'x')->count();
    }

    public function late(Carbon $before): iterable
    {
        $n = $this->open()->where('created_at', '<', $before)->count();
        if ($n > 0) {
            yield ['area' => Area::nation()->id, 'n' => $n, 'right' => static::RIGHT];
        }
    }

    public function photo(User $me, string $id): ?string
    {
        return null;
    }
}
