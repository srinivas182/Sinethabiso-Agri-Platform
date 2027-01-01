<?php

namespace Modules\Payments;

/**
 * A licensed service that moves the money. We never hold it: we only say who gets how much, and hear what became of it.
 *
 * A service must take our number as its own key. The same number sent twice is then paid once.
 */
interface Payer
{
    /**
     * @param  list<array{number: string, kind: string, details: array<string, string>, cents: int}>  $orders
     * @return array<string, array{state: string, id: string|null, why: string|null}> Number => sent, paid or failed. What is missing stays "sent" until a person or the service tells us
     *
     * @throws CannotPay
     */
    public function pay(array $orders): array;
}
