<?php

namespace App\Platform\Modules;

use App\Platform\History\History;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Switches modules on and off. Switching off only hides a module:
 * its tables and its data always stay, and come back when it is on again.
 */
class ModuleManager
{
    private const CACHE = 'tshala.module-states';

    /** @var array<string, bool>|null */
    private ?array $states = null;

    public function __construct(private readonly ModuleRegistry $registry, private readonly History $history) {}

    public function isOn(string $key): bool
    {
        $module = $this->registry->all()[$key] ?? null;

        return $module !== null && $module->ready && ($this->states()[$key] ?? $module->onByDefault);
    }

    /** @return list<string> Modules that would change together with this one, itself not included */
    public function alsoChanges(string $key, bool $on): array
    {
        $related = $on ? $this->registry->needsOf($key) : $this->registry->dependentsOf($key);

        return array_values(array_filter($related, fn (string $other) => $this->isOn($other) !== $on));
    }

    /** @return list<string> Every module that changed */
    public function switch(string $key, bool $on): array
    {
        $module = $this->registry->find($key);
        if ($on && ! $module->ready) {
            throw new ModuleException("{$module->name} is still being built.");
        }

        $keys = array_values(array_filter(
            [...$this->alsoChanges($key, $on), $key],
            fn (string $other) => $this->isOn($other) !== $on,
        ));
        foreach ($on ? $keys : [] as $other) {
            if (! $this->registry->find($other)->ready) {
                throw new ModuleException("{$module->name} needs {$this->registry->find($other)->name}, which is still being built.");
            }
        }

        DB::transaction(function () use ($keys, $on): void {
            foreach ($keys as $other) {
                ModuleState::updateOrCreate(['key' => $other], ['is_on' => $on]);
                $this->history->record(
                    $on ? 'module.on' : 'module.off', 'module', $other, $this->registry->find($other)->name,
                    ['on' => ! $on], ['on' => $on],
                );
            }
        });
        Cache::forget(self::CACHE);
        $this->states = null;

        return $keys;
    }

    /** @return array<string, bool> */
    private function states(): array
    {
        // Asked on every page, so it is read from the cache. The short life is a safety net.
        return $this->states ??= Cache::remember(
            self::CACHE, 300, fn () => ModuleState::query()->pluck('is_on', 'key')->map(fn ($on) => (bool) $on)->all(),
        );
    }
}
