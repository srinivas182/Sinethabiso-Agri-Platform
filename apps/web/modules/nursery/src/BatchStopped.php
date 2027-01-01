<?php

namespace Modules\Nursery;

use App\Models\User;

/** These plants are not good. A module that knows who got them tells those people, in the same transaction. */
final readonly class BatchStopped
{
    /** @param list<string> $batches */
    public function __construct(public User $by, public array $batches) {}
}
