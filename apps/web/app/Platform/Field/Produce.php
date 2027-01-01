<?php

namespace App\Platform\Field;

use App\Platform\Modules\ModuleManager;
use Closure;
use Illuminate\Support\Carbon;

/**
 * What can be put on a scale. The modules that know plants and animals say so here, and also when
 * nobody may eat something yet. Who weighs does not know those modules.
 */
class Produce
{
    /** @var list<array{string, Closure(): list<array{key: string, name: array<string, string>, picture: string, unit: string}>}> */
    private array $offers = [];

    /** @var list<array{string, Closure(list<string>, Carbon): array<string, array<string, array{until: string, why: string}|null>>}> */
    private array $farms = [];

    /** @param Closure(): list<array{key: string, name: array<string, string>, picture: string, unit: string}> $offer The unit is kg or eggs. */
    public function offer(string $module, Closure $offer): void
    {
        $this->offers[] = [$module, $offer];
    }

    /** @param Closure(list<string>, Carbon): array<string, array<string, array{until: string, why: string}|null>> $farm Farmer => product => why it must wait on this day, or null when it may be sold. */
    public function farm(string $module, Closure $farm): void
    {
        $this->farms[] = [$module, $farm];
    }

    /** @var array{string, Closure(): array<string, array<string, int>>}|null */
    private ?array $prices = null;

    /** @param Closure(): array<string, array<string, int>> $prices Product => grade => cents for one kg or one egg, as they are today. */
    public function prices(string $module, Closure $prices): void
    {
        $this->prices = [$module, $prices];
    }

    /** @return list<array{key: string, name: array<string, string>, picture: string, unit: string, prices?: array<string, int>}> */
    public function all(): array
    {
        $all = [];
        foreach ($this->offers as [$module, $offer]) {
            if ($this->isOn($module)) {
                $all = [...$all, ...$offer()];
            }
        }
        if ($this->prices !== null && $this->isOn($this->prices[0])) {
            $prices = ($this->prices[1])();
            $all = array_map(fn (array $one): array => isset($prices[$one['key']]) ? [...$one, 'prices' => $prices[$one['key']]] : $one, $all);
        }

        return $all;
    }

    /** @return array{key: string, name: array<string, string>, picture: string, unit: string, prices?: array<string, int>}|null */
    public function find(string $key): ?array
    {
        foreach ($this->all() as $one) {
            if ($one['key'] === $key) {
                return $one;
            }
        }

        return null;
    }

    /**
     * What these farmers have.
     *
     * @param  list<string>  $farmers
     * @return array<string, array<string, array{until: string, why: string}|null>>
     */
    public function of(array $farmers, Carbon $day): array
    {
        $all = [];
        foreach ($this->farms as [$module, $farm]) {
            if ($farmers !== [] && $this->isOn($module)) {
                foreach ($farm($farmers, $day) as $farmer => $products) {
                    $all[$farmer] = [...$all[$farmer] ?? [], ...$products];
                }
            }
        }

        return $all;
    }

    private function isOn(string $module): bool
    {
        return app(ModuleManager::class)->isOn($module);
    }
}
