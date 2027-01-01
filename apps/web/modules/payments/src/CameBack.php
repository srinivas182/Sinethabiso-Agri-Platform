<?php

namespace Modules\Payments;

/** A payment did not arrive. What was earned is open again. */
class CameBack
{
    /** @param bool $left The money had left the bank already */
    public function __construct(public readonly Payment $payment, public readonly bool $left) {}
}
