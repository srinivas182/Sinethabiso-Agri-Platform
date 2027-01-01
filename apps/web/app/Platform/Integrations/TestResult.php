<?php

namespace App\Platform\Integrations;

final readonly class TestResult
{
    private function __construct(public bool $works, public string $message) {}

    public static function works(string $message): self
    {
        return new self(true, $message);
    }

    public static function fails(string $message): self
    {
        return new self(false, $message);
    }
}
