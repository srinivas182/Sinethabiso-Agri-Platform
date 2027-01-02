<?php

namespace App\Platform\Screens;

use Closure;

/**
 * Small numbers that modules put on every page, like the bell.
 * They are kept here and not in Inertia, because Inertia forgets them after the first page when the program stays in memory.
 */
class Badges
{
    /** @var array<string, Closure(): mixed> */
    private array $all = [];

    /** @param Closure(): mixed $badge */
    public function add(string $name, Closure $badge): void
    {
        $this->all[$name] = $badge;
    }

    /** @return array<string, Closure(): mixed> */
    public function all(): array
    {
        return $this->all;
    }
}
