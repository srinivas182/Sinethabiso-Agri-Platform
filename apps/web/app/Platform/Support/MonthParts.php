<?php

namespace App\Platform\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Makes the monthly parts of a big table ahead of time. Dates before the first part go to the default part. */
class MonthParts
{
    private const MONTHS_AHEAD = 3;

    /** @return list<string> Names of the parts that were made now */
    public function prepare(string $table): array
    {
        $made = [];
        $month = Carbon::now('UTC')->startOfMonth();

        for ($i = 0; $i <= self::MONTHS_AHEAD; $i++, $month = $month->copy()->addMonth()) {
            $name = "{$table}_".$month->format('Y_m');
            if (DB::scalar('SELECT to_regclass(?)', [$name]) !== null) {
                continue;
            }
            // Only our own names and dates go into this statement, never input from a person.
            DB::unprepared(sprintf("CREATE TABLE %s PARTITION OF %s FOR VALUES FROM ('%s') TO ('%s')", $name, $table, $month->toIso8601String(), $month->copy()->addMonth()->toIso8601String()));
            $made[] = $name;
        }

        return $made;
    }
}
