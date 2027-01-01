<?php

namespace Modules\Alerts;

use App\Platform\People\Area;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class KeepReport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 300;

    public function __construct(private readonly string $area, private readonly string $every) {}

    public function handle(Reports $reports): void
    {
        $area = Area::find($this->area);
        if ($area !== null) {
            $reports->keep($area, $this->every, ...Reports::period($this->every));
        }
    }
}
