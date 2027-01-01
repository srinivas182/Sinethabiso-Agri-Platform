<?php

namespace Modules\PhotoAi;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Erases our photo at the service. It tries for two days and then every night, and the page shows what is still there. */
class ForgetPhoto implements ShouldQueue
{
    use Queueable;

    public int $tries = 8;

    /** @var list<int> */
    public array $backoff = [60, 600, 3600, 14400, 28800, 43200, 86400];

    public function __construct(private readonly string $look) {}

    public function handle(PhotoAi $ai): void
    {
        $look = Look::find($this->look);
        $eyes = $ai->eyes();
        if ($look?->token === null || $eyes === null || $eyes->key() !== $look->service) {
            return;
        }
        $eyes->forget($look->token);
        $look->update(['token' => null]);
    }
}
