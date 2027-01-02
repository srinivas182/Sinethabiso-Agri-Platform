<?php

namespace App\Platform\History;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/** Closes the new lines of the change history, and reads some of the old ones again. */
class SealHistory implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $uniqueFor = 900;

    /** @param bool $all Somebody asked to look at everything now */
    public function __construct(private readonly bool $all = false) {}

    public function uniqueId(): string
    {
        return $this->all ? 'all' : 'new';
    }

    public function handle(Seals $seals): void
    {
        $seals->close();
        while ($seals->add() === 500);
        // A day has 144 rounds. With 400 parts each, a year of history is read again every day.
        $broken = $seals->check($this->all ? 60000 : 400);
        if ($broken > 0) {
            Log::critical('The change history was touched', ['parts' => $broken]);
        }
    }
}
