<?php

namespace Modules\Market\Pay;

/** A licensed service that takes the money of a buyer. The platform never holds it. */
interface PayService
{
    public function key(): string;

    /** @return array{ref: string, url: string} Where the buyer pays */
    public function start(string $id, int $cents, string $about): array;

    /** Asks the service itself. What a browser says is never enough. */
    public function isPaid(string $ref): bool;
}
