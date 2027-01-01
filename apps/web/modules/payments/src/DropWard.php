<?php

namespace Modules\Payments;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Gives the slips of one ward back after a list went away. */
class DropWard implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public int $timeout = 600;

    public function __construct(private readonly string $run, private readonly string $ward) {}

    public function handle(Runs $runs): void
    {
        $run = Run::find($this->run);
        $run !== null && $run->state === 'gone' && $runs->dropWard($run, $this->ward);
    }
}
