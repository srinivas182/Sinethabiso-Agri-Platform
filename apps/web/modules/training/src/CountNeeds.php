<?php

namespace Modules\Training;

use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Counts one ward again, or every ward. Forty marks in one minute are one count. */
class CountNeeds implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public function __construct(private readonly ?string $ward = null) {}

    public function uniqueId(): string
    {
        return $this->ward ?? 'all';
    }

    public function handle(Needs $needs, ModuleManager $modules): void
    {
        if (! $modules->isOn('training')) {
            return;
        }
        if ($this->ward !== null) {
            $ward = Area::find($this->ward);
            if ($ward !== null) {
                $needs->count($ward);
            }

            return;
        }
        // Every ward is its own small job, so that a nation never blocks the queue.
        Area::query()->where('level', 'ward')->whereNull('closed_at')->select('id')->lazyById(500)->each(fn (Area $one) => self::dispatch($one->id));
    }
}
