<?php

namespace App\Platform\Field;

use App\Platform\Modules\ModuleManager;

/** What an auditor can choose from, by module. */
class ProofParts
{
    /** @var array<string, array{string, string, string, class-string<Proof>}> kind => module, name of many, picture, class */
    private array $all = [];

    /** @param class-string<Proof> $class */
    public function add(string $module, string $kind, string $name, string $picture, string $class): void
    {
        $this->all[$kind] = [$module, $name, $picture, $class];
    }

    public function find(string $kind): ?Proof
    {
        return isset($this->all[$kind]) && $this->isOn($kind) ? app($this->all[$kind][3]) : null;
    }

    /** @return list<array{kind: string, name: string, picture: string}> */
    public function names(): array
    {
        $all = [];
        foreach ($this->all as $kind => [, $name, $picture]) {
            if ($this->isOn($kind)) {
                $all[] = ['kind' => $kind, 'name' => $name, 'picture' => $picture];
            }
        }

        return $all;
    }

    private function isOn(string $kind): bool
    {
        return app(ModuleManager::class)->isOn($this->all[$kind][0]);
    }
}
