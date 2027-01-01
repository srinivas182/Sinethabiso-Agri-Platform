<?php

namespace App\Platform\People;

use App\Models\User;
use App\Platform\Modules\ModuleManager;
use Closure;

/** The phones a person signed in with. The module that knows them offers the list. */
class PersonPhones
{
    /** @var array<string, Closure(User): list<array<string, mixed>>> */
    private array $offers = [];

    /** @param Closure(User): list<array<string, mixed>> $list */
    public function offer(string $module, Closure $list): void
    {
        $this->offers[$module] = $list;
    }

    /** @return list<array<string, mixed>> */
    public function of(User $person): array
    {
        $phones = [];
        foreach ($this->offers as $module => $list) {
            if (app(ModuleManager::class)->isOn($module)) {
                $phones = [...$phones, ...$list($person)];
            }
        }

        return $phones;
    }
}
