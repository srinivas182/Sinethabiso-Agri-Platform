<?php

namespace Modules\Funders;

use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One programme, in the queue. A funder never waits for a count. */
class CountProgramme implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public function __construct(private readonly string $programme) {}

    public function uniqueId(): string
    {
        return $this->programme;
    }

    public function handle(Count $count): void
    {
        $programme = Programme::find($this->programme);
        if ($programme !== null) {
            $count->programme($programme);
        }
    }
}
