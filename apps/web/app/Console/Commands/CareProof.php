<?php

namespace App\Console\Commands;

use App\Platform\History\Seals;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Runs in a practice database that was made from a backup. Can we read it, is it whole, and did nobody change it? */
class CareProof extends Command
{
    protected $signature = 'tshala:proof';

    protected $description = 'For the caretaker: look if a restored database is whole';

    public function handle(Seals $seals): int
    {
        try {
            $tables = (int) DB::scalar("SELECT count(*) FROM pg_tables WHERE schemaname = 'public'");
            $counts = [];
            foreach (['areas', 'users', 'farmers', 'history_entries'] as $table) {
                $counts[$table] = DB::table($table)->count();
            }
            // The seals say if a line of the history is missing or was changed.
            $broken = $seals->check();
            $last = DB::table('history_entries')->max('happened_at');
            $ok = $tables > 50 && $counts['areas'] > 0 && $broken === 0;
            $this->line((string) json_encode(['ok' => $ok, 'tables' => $tables, ...$counts, 'broken' => $broken, 'last' => $last]));

            return $ok ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $problem) {
            report($problem);
            $this->line((string) json_encode(['ok' => false]));

            return self::FAILURE;
        }
    }
}
