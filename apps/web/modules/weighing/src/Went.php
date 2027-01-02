<?php

namespace Modules\Weighing;

use App\Platform\Modules\ModuleManager;
use Closure;

/** Where food went after it left. The scale does not know who sells it. */
class Went
{
    /** @var array{string, Closure(list<string>): array<string, array{kind: string, place: string}>}|null */
    private ?array $find = null;

    /** @param Closure(list<string>): array<string, array{kind: string, place: string}> $find Number of a load => what kind of buyer got most of it, and where. Never a name. */
    public function know(string $module, Closure $find): void
    {
        $this->find = [$module, $find];
    }

    /**
     * @param  list<string>  $lots
     * @return array<string, array{kind: string, place: string}>
     */
    public function of(array $lots): array
    {
        return $lots !== [] && $this->find !== null && app(ModuleManager::class)->isOn($this->find[0]) ? ($this->find[1])($lots) : [];
    }
}
