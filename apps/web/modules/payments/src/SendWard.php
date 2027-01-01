<?php

namespace Modules\Payments;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Sends the payments of one ward. When the line breaks, it goes on where it was. */
class SendWard implements ShouldQueue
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
        $run !== null && $runs->send($run, $this->ward);
    }
}
