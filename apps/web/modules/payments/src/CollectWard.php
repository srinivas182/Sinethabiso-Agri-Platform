<?php

namespace Modules\Payments;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Works out what the farmers of one ward get. */
class CollectWard implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public int $timeout = 600;

    public function __construct(private readonly string $run, private readonly string $ward) {}

    public function handle(Money $money, Runs $runs): void
    {
        $money->collect($this->run, $this->ward);
        $runs->counted($this->run);
    }
}
