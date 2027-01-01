<?php

namespace App\Platform\People;

final readonly class Role
{
    /**
     * @param  string  $level  The smallest area this role is given for. A wider area is fine too.
     * @param  list<string>  $abilities
     * @param  list<string>  $standard
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $product,
        public string $level,
        public string $sentence,
        public array $abilities,
        public array $standard,
    ) {}

    public function isSensitive(): bool
    {
        return array_intersect($this->abilities, Roles::SENSITIVE) !== [];
    }

    public function isNational(): bool
    {
        return array_intersect($this->abilities, Roles::NATIONAL) !== [];
    }

    public function fits(Area $area): bool
    {
        return array_search($area->level, Area::LEVELS, true) <= array_search($this->level, Area::LEVELS, true);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [
            'key' => $this->key, 'name' => $this->name, 'product' => $this->product, 'level' => $this->level,
            'sentence' => $this->sentence, 'abilities' => $this->abilities, 'sensitive' => $this->isSensitive(),
            'changed' => array_diff($this->abilities, $this->standard) !== [] || array_diff($this->standard, $this->abilities) !== [],
        ];
    }
}
