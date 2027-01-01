<?php

namespace Modules\PhotoAi;

/** What a service thinks it sees. There is no place here for a treatment, a spray or a dose, on purpose. */
final readonly class Seen
{
    /** @param list<array{key: string, name: string, latin: string|null, sure: int}> $suggestions The surest first, in parts of a hundred */
    public function __construct(public bool $plant, public array $suggestions, public ?string $token = null) {}
}
