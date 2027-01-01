<?php

namespace App\Platform\History;

use App\Platform\Support\MonthParts;

/** Makes the monthly parts of the change history ahead of time. */
class HistoryPartitions
{
    public function __construct(private readonly MonthParts $parts) {}

    /** @return list<string> Names of the parts that were made now */
    public function prepare(): array
    {
        return $this->parts->prepare('history_entries');
    }
}
