<?php

namespace Modules\Market;

/** An order went a step further. Fired inside the transaction, so that who listens writes it down together with the step. */
final readonly class Moved
{
    public const STEPS = ['booked', 'on the way', 'delivered', 'nobody there', 'cancelled', 'food stopped'];

    /** @param array<string, string> $more */
    public function __construct(public Order $order, public string $step, public array $more = []) {}
}
