<?php

namespace Modules\Payments;

use LogicException;

/** For tests and the demo. No money moves, and every page says so. */
class ExamplePayer implements Payer
{
    public function __construct()
    {
        if (app()->isProduction()) {
            throw new LogicException('The example must never stand in for real money.');
        }
    }

    public function pay(array $orders): array
    {
        $all = [];
        foreach ($orders as $one) {
            // An account that ends with 99 is closed, like some are in real life.
            $closed = str_ends_with($one['details']['number'], '99');
            $all[$one['number']] = ['state' => $closed ? 'failed' : 'paid', 'id' => 'example-'.substr(hash('sha256', $one['number']), 0, 12), 'why' => $closed ? ($one['kind'] === 'bank' ? 'account' : 'phone') : null];
        }

        return $all;
    }
}
