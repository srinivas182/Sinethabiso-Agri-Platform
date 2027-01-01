<?php

namespace Modules\Payments;

/** A payment list was agreed, or all of it is done. Who keeps the books writes it down in the same transaction. */
class RunMoved
{
    public const AGREED = 'agreed';

    public const DONE = 'done';

    public function __construct(public readonly Run $run, public readonly string $what) {}
}
