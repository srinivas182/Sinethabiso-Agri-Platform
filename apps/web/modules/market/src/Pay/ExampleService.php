<?php

namespace Modules\Market\Pay;

use Illuminate\Support\Facades\Cache;

/** For demos and tests. No money moves, and every page says so. It never runs in production. */
class ExampleService implements PayService
{
    public function key(): string
    {
        return 'example';
    }

    public function start(string $id, int $cents, string $about): array
    {
        return ['ref' => "example-{$id}", 'url' => url("/shop/pay/{$id}")];
    }

    public function isPaid(string $ref): bool
    {
        return Cache::get("market.pay:{$ref}") === true;
    }

    public static function pay(string $ref): void
    {
        Cache::put("market.pay:{$ref}", true, 3600);
    }
}
