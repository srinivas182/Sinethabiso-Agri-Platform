<?php

namespace App\Platform\Database;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sums for a whole region or nation may come from a read copy of the database, some seconds old, so that they never slow down the scale.
 * Without a copy, or when it does not answer, the first database does it.
 */
class Copy
{
    public static function db(): Connection
    {
        if (config('database.connections.copy') === null || Cache::get('copy.down') === true) {
            return DB::connection();
        }
        try {
            $copy = DB::connection('copy');
            $copy->getPdo();

            return $copy;
        } catch (Throwable $problem) {
            report($problem);
            // Nobody waits for it again in the next minute.
            Cache::put('copy.down', true, 60);

            return DB::connection();
        }
    }
}
