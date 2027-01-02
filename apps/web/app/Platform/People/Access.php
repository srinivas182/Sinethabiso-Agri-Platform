<?php

namespace App\Platform\People;

use App\Models\User;
use App\Platform\Modules\ModuleManager;
use Illuminate\Database\Eloquent\Collection;

/** The only place that decides who may do what, and where. */
class Access
{
    /** @var array<string, Collection<int, Assignment>> */
    private array $assignments = [];

    /** @var array<string, list<array{string, Assignment}>> */
    private array $standing = [];

    public function __construct(private readonly Roles $roles, private readonly ModuleManager $modules) {}

    /** @return Collection<int, Assignment> The roles a person has today */
    public function of(User $person): Collection
    {
        return $this->assignments[$person->id] ??= Assignment::query()->now()->where('user_id', $person->id)->with('area')->get();
    }

    public function forget(User $person): void
    {
        unset($this->assignments[$person->id], $this->standing[$person->id]);
    }

    /**
     * For whom this person says yes today. Only the rights to decide go along, and only when one person may have them
     * together with the own ones. Somebody who stands in never passes it on.
     *
     * @return list<array{string, Assignment}> Who is away, and a role of this person
     */
    private function standing(User $person): array
    {
        if (isset($this->standing[$person->id])) {
            return $this->standing[$person->id];
        }
        $this->standing[$person->id] = [];
        $roles = $this->of($person);
        if (! $this->modules->isOn('approvals') || $roles->isEmpty() || $roles->contains(fn (Assignment $one): bool => $one->role === 'farmer' || in_array($one->role, Roles::ALONE, true))) {
            return [];
        }
        $away = StandIn::query()->where('person_id', $person->id)->where('state', 'agreed')->where('from_on', '<=', today()->toDateString())->where('to_on', '>=', today()->toDateString())->pluck('away_id');
        if ($away->isEmpty()) {
            return [];
        }
        $own = $this->ownAbilities($person);
        foreach (Assignment::query()->now()->whereIn('user_id', $away)->whereHas('user', fn ($query) => $query->whereNull('blocked_at'))->with('area')->get() as $one) {
            if (Roles::clash([...$own, ...$this->passes($one->role)]) === null) {
                $this->standing[$person->id][] = [$one->user_id, $one];
            }
        }

        return $this->standing[$person->id];
    }

    /** @return list<string> What a person who stands in may do for somebody with this role */
    public function passes(string $role): array
    {
        $all = array_values(array_intersect($this->roles->find($role)->abilities ?? [], Roles::PASS_ON));

        // Who only looks has nothing to pass on.
        return array_diff($all, ['payments.see']) === [] ? [] : $all;
    }

    /** Is this the same side as the person who asked? It is the same person, or somebody who may only decide because that person is away. */
    public function sameSide(User $me, ?string $asker, string $ability, ?Area $area = null): bool
    {
        return $asker !== null && ($asker === $me->id || $this->seats($me, $ability, $area) === [$asker]);
    }

    /**
     * Whose rights a person uses here. The own ones come first.
     *
     * @return list<string>
     */
    public function seats(User $me, string $ability, ?Area $area = null): array
    {
        $seats = [];
        foreach ([...$this->of($me)->map(fn (Assignment $one): array => [$me->id, $one])->all(), ...$this->standing($me)] as [$who, $one]) {
            if (in_array($ability, $this->abilitiesOf($who === $me->id, $one->role), true) && ($area === null || $area->isIn($one->area->path))) {
                $seats[] = $who;
            }
        }

        return array_values(array_unique($seats));
    }

    /** "Themba", or "Themba, for Johan" when Johan is away. */
    public function signature(User $me, string $ability, ?Area $area = null): string
    {
        $seat = $this->seats($me, $ability, $area)[0] ?? $me->id;
        if ($seat === $me->id) {
            return $me->name;
        }

        return $me->name.', for '.User::whereKey($seat)->value('name');
    }

    /** @return list<string> */
    private function abilitiesOf(bool $own, string $role): array
    {
        return $own ? $this->roles->find($role)->abilities ?? [] : $this->passes($role);
    }

    /** @return list<string> The areas where somebody may do this, without those below */
    public function areaIds(User $person, string $ability): array
    {
        return array_map(fn (string $path): string => basename(rtrim($path, '/')), $this->where($person, $ability));
    }

    public function may(User $person, string $ability, ?Area $area = null): bool
    {
        foreach ($this->where($person, $ability) as $path) {
            if ($area === null || $area->isIn($path)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> The paths of the areas where a person may do this */
    public function where(User $person, string $ability): array
    {
        $paths = [];
        // The first owner runs the installation, also before anybody has a role.
        if ($person->is_owner && in_array($ability, $this->roles->find('platform-hq')->abilities ?? [], true)) {
            $paths[] = Area::nation()->path;
        }
        foreach ($this->of($person) as $assignment) {
            if (in_array($ability, $this->roles->find($assignment->role)->abilities ?? [], true)) {
                $paths[] = $assignment->area->path;
            }
        }
        foreach (in_array($ability, Roles::PASS_ON, true) ? $this->standing($person) : [] as [, $one]) {
            if (in_array($ability, $this->passes($one->role), true)) {
                $paths[] = $one->area->path;
            }
        }

        return array_values(array_unique($paths));
    }

    /** @return list<string> */
    public function abilities(User $person): array
    {
        $abilities = $this->ownAbilities($person);
        foreach ($this->standing($person) as [, $one]) {
            $abilities = [...$abilities, ...$this->passes($one->role)];
        }

        return array_values(array_unique($abilities));
    }

    /** @return list<string> */
    private function ownAbilities(User $person): array
    {
        $abilities = $person->is_owner ? $this->roles->find('platform-hq')->abilities ?? [] : [];
        foreach ($this->of($person) as $assignment) {
            $abilities = [...$abilities, ...$this->roles->find($assignment->role)->abilities ?? []];
        }

        return array_values(array_unique($abilities));
    }

    public function needsSecondStep(User $person): bool
    {
        return $person->is_owner || array_intersect($this->abilities($person), Roles::SENSITIVE) !== [];
    }
}
