<?php

namespace App\Platform\Field;

use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use Closure;

/**
 * The numbers that somebody in the office may ask for in plain words. Each is a fixed, safe question to our own data.
 * Nobody writes a query: words or the AI only choose one of these, and the rights of the person decide.
 *
 * @phpstan-type Told array{value: string, text: string, href: string, tone?: string}
 * @phpstan-type OneNumber array{key: string, name: string, words: string, right: string, picture: string, tell: Closure(Area): (Told|null)}
 */
class Numbers
{
    /** @var array<string, array{string, OneNumber}> */
    private array $all = [];

    /**
     * @param  string  $name  As the person reads it, like "Farmers"
     * @param  string  $words  Words that ask for it
     * @param  Closure(Area): (Told|null)  $tell  Null: nothing was counted yet
     */
    public function add(string $module, string $key, string $name, string $words, string $right, string $picture, Closure $tell): void
    {
        $this->all[$key] = [$module, ['key' => $key, 'name' => $name, 'words' => $words, 'right' => $right, 'picture' => $picture, 'tell' => $tell]];
    }

    /** @return array<string, OneNumber> Only of modules that are on */
    public function all(): array
    {
        return array_map(fn (array $one): array => $one[1], array_filter($this->all, fn (array $one): bool => app(ModuleManager::class)->isOn($one[0])));
    }
}
