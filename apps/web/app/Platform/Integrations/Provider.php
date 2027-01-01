<?php

namespace App\Platform\Integrations;

/** An outside service that can be connected, and the fields it asks for. */
final readonly class Provider
{
    /**
     * @param  list<array{name: string, label: string, help: string, secret: bool}>  $fields
     * @param  class-string<Tester>|null  $tester  Empty while the connection is not built yet
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $group,
        public string $purpose,
        public string $icon,
        public array $fields = [],
        public ?string $tester = null,
        public ?int $sprint = null,
    ) {}

    public function isReady(): bool
    {
        return $this->tester !== null;
    }
}
