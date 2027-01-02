<?php

namespace App\Platform\Field;

use App\Models\User;
use App\Platform\Modules\ModuleManager;
use Illuminate\Support\Facades\Cache;

/** Everything that waits for a yes, from every module that is on. */
class YesParts
{
    /** @var array<string, array{string, string, string, class-string<Asks>}> kind => module, name, who decides, class */
    private array $all = [];

    /** @param class-string<Asks> $class */
    public function add(string $module, string $kind, string $name, string $who, string $class): void
    {
        $this->all[$kind] = [$module, $name, $who, $class];
    }

    /** @return array<string, Asks> */
    public function on(): array
    {
        return array_map(fn (array $one): Asks => app($one[3]), array_filter($this->all, fn (array $one): bool => app(ModuleManager::class)->isOn($one[0])));
    }

    public function find(string $kind): ?Asks
    {
        return $this->on()[$kind] ?? null;
    }

    /** @return list<array{kind: string, name: string, who: string}> */
    public function names(): array
    {
        $all = [];
        foreach ($this->all as $kind => [$module, $name, $who]) {
            if (app(ModuleManager::class)->isOn($module)) {
                $all[] = ['kind' => $kind, 'name' => $name, 'who' => $who];
            }
        }

        return $all;
    }

    /** @return array<string, int> Only what is not zero. Kept for half a minute, because every page shows it. */
    public function counts(User $me): array
    {
        return Cache::remember("yes.counts:{$me->id}", 30, fn (): array => array_filter(array_map(fn (Asks $one): int => $one->count($me), $this->on())));
    }

    public function changed(User $me): void
    {
        Cache::forget("yes.counts:{$me->id}");
    }
}
