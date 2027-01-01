<?php

namespace App\Platform\Field;

use App\Platform\Modules\ModuleManager;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * A message that is only for some people, like the farmers of one stop of a car. The module that writes such a
 * message says here who they are. So the rules about yes, no and the night stay in one place.
 */
class Audiences
{
    /** @var array<string, array{string, Closure(Builder<covariant \Illuminate\Database\Eloquent\Model>, string): mixed}> */
    private array $all = [];

    /** @param Closure(Builder<covariant \Illuminate\Database\Eloquent\Model>, string): mixed $only Gets a question about farmers and the id after the ":" */
    public function add(string $module, string $name, Closure $only): void
    {
        $this->all[$name] = [$module, $only];
    }

    /** @param Builder<covariant \Illuminate\Database\Eloquent\Model> $query */
    public function only(Builder $query, ?string $about): void
    {
        [$name, $id] = [...explode(':', (string) $about, 2), ''];
        if (! isset($this->all[$name])) {
            return;
        }
        [$module, $only] = $this->all[$name];
        // A module that is off knows nobody, so nobody gets it. Never everybody.
        app(ModuleManager::class)->isOn($module) ? $only($query, $id) : $query->whereRaw('false');
    }
}
