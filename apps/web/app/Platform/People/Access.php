<?php

namespace App\Platform\People;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** The only place that decides who may do what, and where. */
class Access
{
    /** @var array<string, Collection<int, Assignment>> */
    private array $assignments = [];

    public function __construct(private readonly Roles $roles) {}

    /** @return Collection<int, Assignment> The roles a person has today */
    public function of(User $person): Collection
    {
        return $this->assignments[$person->id] ??= Assignment::query()->now()->where('user_id', $person->id)->with('area')->get();
    }

    public function forget(User $person): void
    {
        unset($this->assignments[$person->id]);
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

        return array_values(array_unique($paths));
    }

    /** @return list<string> */
    public function abilities(User $person): array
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
