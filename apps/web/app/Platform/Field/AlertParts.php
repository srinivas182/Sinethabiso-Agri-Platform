<?php

namespace App\Platform\Field;

use App\Platform\Modules\ModuleManager;
use Closure;

/**
 * What can go wrong, by module. Each module only says what is wrong and where.
 * Who hears it, how often and by which way is decided in one place.
 *
 * @phpstan-type Draft array{key: string, kind: string, area: string, tone: string, picture: string, title: string, text: string, href: string, for?: string|null, right?: string, not?: string|null, here?: bool}
 */
class AlertParts
{
    /** @var list<array{string, Closure(): iterable<Draft>}> */
    private array $all = [];

    /** @param Closure(): iterable<Draft> $find "area" is an id. With "for" it goes to one person, and else to who leads that area. With "here" never to the area above. */
    public function find(string $module, Closure $find): void
    {
        $this->all[] = [$module, $find];
    }

    /** @return iterable<Draft> */
    public function all(): iterable
    {
        foreach ($this->all as [$module, $find]) {
            if (app(ModuleManager::class)->isOn($module)) {
                yield from $find();
            }
        }
    }
}
