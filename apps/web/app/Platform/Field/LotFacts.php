<?php

namespace App\Platform\Field;

use App\Platform\Modules\ModuleManager;
use Closure;

/**
 * What each module knows about one load of food: sprays, if it was stopped. Never a name of a farmer.
 *
 * @phpstan-type Load array{number: string, product: string, slips: list<array{farmer: string, day: string}>}
 * @phpstan-type Fact array{key: string, picture: string, title: string, text: string, ok: bool}
 */
class LotFacts
{
    /** @var list<array{string, Closure(Load): iterable<Fact>}> */
    private array $all = [];

    /** @param Closure(Load): iterable<Fact> $tell */
    public function tell(string $module, Closure $tell): void
    {
        $this->all[] = [$module, $tell];
    }

    /**
     * @param  Load  $load
     * @return list<Fact>
     */
    public function of(array $load): array
    {
        $facts = [];
        foreach ($this->all as [$module, $tell]) {
            if (app(ModuleManager::class)->isOn($module)) {
                array_push($facts, ...$tell($load));
            }
        }

        return $facts;
    }
}
