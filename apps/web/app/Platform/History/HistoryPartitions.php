<?php

namespace App\Platform\History;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Makes the monthly parts of the change history ahead of time. */
class HistoryPartitions
{
    private const MONTHS_AHEAD = 3;

    /** @return list<string> Names of the parts that were made now */
    public function prepare(): array
    {
        $made = [];
        $month = Carbon::now('UTC')->startOfMonth();

        for ($i = 0; $i <= self::MONTHS_AHEAD; $i++, $month = $month->copy()->addMonth()) {
            $name = 'history_entries_'.$month->format('Y_m');
            if (DB::scalar('SELECT to_regclass(?)', [$name]) !== null) {
                continue;
            }
            // Only dates made here go into this statement, never input from a person.
            DB::unprepared(sprintf(
                "CREATE TABLE %s PARTITION OF history_entries FOR VALUES FROM ('%s') TO ('%s')",
                $name, $month->toIso8601String(), $month->copy()->addMonth()->toIso8601String(),
            ));
            $made[] = $name;
        }

        return $made;
    }
}
