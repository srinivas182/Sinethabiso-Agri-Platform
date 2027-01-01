<?php

namespace App\Platform\Health;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** A tiny job that proves the background workers are alive. */
class WorkerBeat implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        Cache::put(Health::WORKER_BEAT, now()->toIso8601String(), 3600);
    }
}
