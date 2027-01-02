<?php

namespace App\Platform\Health;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** A tiny job that proves the background workers are alive, and shows how long a job waits. */
class WorkerBeat implements ShouldQueue
{
    use Queueable;

    public const LAG = 'watch.lag';

    private readonly int $from;

    public function __construct()
    {
        $this->from = now()->getTimestamp();
    }

    public function handle(): void
    {
        Cache::put(Health::WORKER_BEAT, now()->toIso8601String(), 3600);
        Cache::put(self::LAG, max(0, now()->getTimestamp() - $this->from), 3600);
    }
}
