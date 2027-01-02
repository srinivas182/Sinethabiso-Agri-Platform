<?php

namespace Modules\Approvals;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use App\Platform\People\Role;
use App\Platform\People\Roles;
use App\Platform\People\StandIn;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Who says yes while somebody is away. It ends by itself, and about money of the nation a second person agrees to it. */
class StandIns
{
    /** Longer than this is not a holiday. Then the role goes to somebody else. */
    public const DAYS = 42;

    public function __construct(private readonly Access $access, private readonly Roles $roles, private readonly History $history) {}

    /** @return list<string> What goes along to the other person */
    public function passes(User $away): array
    {
        return array_values(array_unique(array_merge(...$this->access->of($away)->map(fn (Assignment $one): array => $this->access->passes($one->role))->all(), ...[[]])));
    }

    /**
     * Who could do it: people who already decide about the same things, in this area or around it.
     *
     * @return list<array{id: string, name: string, role: string, area: string}>
     */
    public function candidates(User $away): array
    {
        $passes = $this->passes($away);
        if ($passes === []) {
            return [];
        }
        $keys = array_keys(array_filter($this->roles->all(), fn (Role $one): bool => array_intersect($one->abilities, $passes) !== [] && ! in_array($one->key, Roles::ALONE, true)));
        $around = $this->access->of($away)->map(fn (Assignment $one): array => [$one->area_id, $one->area->parent_id])->flatten()->filter()->unique()->values();
        $rows = Assignment::query()->now()->whereIn('role', $keys)->where('user_id', '!=', $away->id)->whereHas('user', fn ($query) => $query->whereNull('blocked_at'))
            ->whereHas('area', fn ($query) => $query->whereIn('areas.id', $around)->orWhereIn('areas.parent_id', $around))->with(['user', 'area'])->limit(200)->get();
        $all = [];
        foreach ($rows as $one) {
            if (! isset($all[$one->user_id]) && $this->why($away, $one->user) === null) {
                $all[$one->user_id] = ['id' => $one->user_id, 'name' => $one->user->name, 'role' => $this->roles->find($one->role)->name ?? '', 'area' => $one->area->name];
            }
        }
        usort($all, fn (array $one, array $other): int => $one['name'] <=> $other['name']);

        return array_slice($all, 0, 60);
    }

    /** Why this person cannot do it. Null when it is fine. */
    private function why(User $away, User $person): ?string
    {
        $roles = $this->access->of($person);

        return match (true) {
            $person->is($away) => 'Choose another person.',
            $person->blocked_at !== null, $roles->isEmpty(), $roles->contains(fn (Assignment $one): bool => $one->role === 'farmer' || in_array($one->role, Roles::ALONE, true)) => "{$person->name} cannot do this.",
            default => Roles::clash([...array_merge(...$roles->map(fn (Assignment $one): array => $this->roles->find($one->role)->abilities ?? [])->all()), ...$this->passes($away)]),
        };
    }

    public function ask(User $away, User $person, Carbon $from, Carbon $to): StandIn
    {
        $why = match (true) {
            $this->passes($away) === [] => 'Nobody waits for your yes, so nobody must stand in.',
            $to->lt($from) || $to->lt(today()) => 'Choose the last day.',
            $from->diffInDays($to) > self::DAYS => 'This is too long. At most 6 weeks. For longer, give the role to somebody.',
            default => $this->why($away, $person),
        };
        if ($why !== null) {
            throw new Wrong($why);
        }

        return DB::transaction(function () use ($away, $person, $from, $to): StandIn {
            User::whereKey($away->id)->lockForUpdate()->first();
            // One at a time. The newest counts.
            StandIn::query()->where('away_id', $away->id)->whereIn('state', ['asks', 'agreed'])->where('to_on', '>=', $from->toDateString())->where('from_on', '<=', $to->toDateString())->update(['state' => 'ended', 'updated_at' => now()]);
            $second = array_intersect($this->passes($away), Roles::NATIONAL) !== [];
            $one = StandIn::create(['away_id' => $away->id, 'away_name' => $away->name, 'person_id' => $person->id, 'person_name' => $person->name, 'from_on' => $from, 'to_on' => $to, 'state' => $second ? 'asks' : 'agreed']);
            $this->history->record('stand-in.asked', 'person', $person->id, $person->name, after: ['for' => $away->name, 'from' => $from->toDateString(), 'to' => $to->toDateString()], actor: $away);
            $this->access->forget($person);

            return $one;
        });
    }

    public function mayDecide(User $me, StandIn $one): bool
    {
        return $one->state === 'asks' && ! in_array($me->id, [$one->away_id, $one->person_id], true) && $this->access->may($me, 'people.manage', Area::nation());
    }

    public function decide(User $by, StandIn $one, bool $yes, ?string $why): void
    {
        DB::transaction(function () use ($by, $one, $yes, $why): void {
            $one = StandIn::with('person')->whereKey($one->id)->lockForUpdate()->firstOrFail();
            match (true) {
                $one->state !== 'asks' => throw new Wrong('Somebody decided already.'),
                ! $this->mayDecide($by, $one) => throw new Wrong('Another person decides about this.'),
                default => null,
            };
            $one->update(['state' => $yes ? 'agreed' : 'refused', 'agreed_by' => $by->name, 'why' => $why]);
            $this->history->record($yes ? 'stand-in.agreed' : 'stand-in.refused', 'person', $one->person_id, $one->person_name, after: ['for' => $one->away_name], reason: $why, actor: $by);
            $this->access->forget($one->person);
        });
    }

    /** Back earlier, or the other person cannot. Both can end it. */
    public function end(User $by, StandIn $one): void
    {
        DB::transaction(function () use ($by, $one): void {
            $one = StandIn::with('person')->whereKey($one->id)->lockForUpdate()->firstOrFail();
            if (! in_array($one->state, ['asks', 'agreed'], true)) {
                throw new Wrong('This is over already.');
            }
            $one->update(['state' => 'ended']);
            $this->history->record('stand-in.ended', 'person', $one->person_id, $one->person_name, after: ['for' => $one->away_name], actor: $by);
            $this->access->forget($one->person);
        });
    }
}
