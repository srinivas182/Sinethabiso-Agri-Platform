<?php

namespace App\Platform\Field;

use App\Platform\Modules\ModuleManager;
use Closure;

/**
 * What is not usual, by module. It is a question and never a blame: each one says why it is shown,
 * and most of them have a good reason.
 *
 * @phpstan-type Odd array{key: string, picture: string, title: string, why: string, area: string, href: string|null, kind?: string|null, about?: string|null}
 */
class OddParts
{
    /** @var list<array{string, Closure(): iterable<Odd>}> */
    private array $all = [];

    /** @param Closure(): iterable<Odd> $find "area" is an id. "kind" and "about" name the proof that belongs to it. */
    public function find(string $module, Closure $find): void
    {
        $this->all[] = [$module, $find];
    }

    /** @return iterable<Odd> */
    public function all(): iterable
    {
        foreach ($this->all as [$module, $find]) {
            if (app(ModuleManager::class)->isOn($module)) {
                yield from $find();
            }
        }
    }
}
