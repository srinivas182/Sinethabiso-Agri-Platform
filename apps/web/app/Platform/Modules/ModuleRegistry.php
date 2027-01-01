<?php

namespace App\Platform\Modules;

/** Finds every module of the core and every extension of this customer, and checks that they fit together. */
class ModuleRegistry
{
    /** @var array<string, ModuleManifest>|null */
    private ?array $modules = null;

    public function __construct(private readonly string $modulesPath, private readonly string $extensionsPath) {}

    /** @return array<string, ModuleManifest> */
    public function all(): array
    {
        return $this->modules ??= $this->discover();
    }

    public function find(string $key): ModuleManifest
    {
        return $this->all()[$key] ?? throw new ModuleException("There is no module \"{$key}\".");
    }

    /**
     * Everything the module needs, also the needs of its needs. Nearest need last, so they can be switched on in order.
     *
     * @return list<string>
     */
    public function needsOf(string $key): array
    {
        $found = [];
        $visit = function (string $current) use (&$visit, &$found, $key): void {
            foreach ($this->find($current)->needs as $need) {
                if ($need !== $key && ! in_array($need, $found, true)) {
                    $visit($need);
                    $found[] = $need;
                }
            }
        };
        $visit($key);

        return $found;
    }

    /** @return list<string> Modules that stop working without this one */
    public function dependentsOf(string $key): array
    {
        return array_values(array_filter(
            array_keys($this->all()),
            fn (string $other) => $other !== $key && in_array($key, $this->needsOf($other), true),
        ));
    }

    /** @return array<string, ModuleManifest> */
    private function discover(): array
    {
        $modules = [];
        foreach ([[$this->modulesPath, false], [$this->extensionsPath, true]] as [$path, $isExtension]) {
            foreach (glob($path.'/*/module.json') ?: [] as $file) {
                $manifest = ModuleManifest::fromFile($file, $isExtension);
                if (isset($modules[$manifest->key])) {
                    throw new ModuleException("Two modules use the key \"{$manifest->key}\".");
                }
                $modules[$manifest->key] = $manifest;
            }
        }
        foreach ($modules as $module) {
            foreach ($module->needs as $need) {
                if (! isset($modules[$need])) {
                    throw new ModuleException("The module \"{$module->key}\" needs \"{$need}\", which is not here.");
                }
            }
        }
        uasort($modules, fn ($a, $b) => [$a->order, $a->name] <=> [$b->order, $b->name]);
        $this->refuseCircles($modules);

        return $modules;
    }

    /** @param array<string, ModuleManifest> $modules */
    private function refuseCircles(array $modules): void
    {
        $done = [];
        $walk = function (string $key, array $trail) use (&$walk, &$done, $modules): void {
            if (in_array($key, $trail, true)) {
                throw new ModuleException('These modules need each other in a circle: '.implode(', ', [...$trail, $key]).'.');
            }
            if (isset($done[$key])) {
                return;
            }
            foreach ($modules[$key]->needs as $need) {
                $walk($need, [...$trail, $key]);
            }
            $done[$key] = true;
        };
        foreach (array_keys($modules) as $key) {
            $walk($key, []);
        }
    }
}
