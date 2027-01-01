<?php

namespace Modules\Weighing;

use App\Platform\Modules\ModuleManager;
use Closure;

/** Why a slip cannot change any more, like money that is on its way for it. The scale does not know those modules. */
class Locks
{
    /** @var list<array{string, Closure(Weighing): (string|null)}> */
    private array $all = [];

    /** @param Closure(Weighing): (string|null) $why */
    public function add(string $module, Closure $why): void
    {
        $this->all[] = [$module, $why];
    }

    public function why(Weighing $slip): ?string
    {
        foreach ($this->all as [$module, $why]) {
            if (app(ModuleManager::class)->isOn($module) && ($reason = $why($slip)) !== null) {
                return $reason;
            }
        }

        return null;
    }
}
