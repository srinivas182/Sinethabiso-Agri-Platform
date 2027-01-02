<?php

namespace Modules\Farmers;

use Generator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * A backup knows farmers who were forgotten later. The caretaker keeps the ids of everybody who was forgotten next to the backups,
 * and after a restore they are forgotten again, before anybody can sign in. An id alone says nothing about a person.
 */
class ForgottenCommand extends Command
{
    protected $signature = 'tshala:forgotten {--again : Read ids from the standard input, and forget them again}';

    protected $description = 'For the caretaker: who was forgotten, and forget them again after a restore';

    public function handle(Forgotten $forgotten): int
    {
        if (! $this->option('again')) {
            foreach (DB::table('farmers')->where('name', Farmer::FORGOTTEN)->lazyById(5000) as $one) {
                $this->line($one->id);
            }

            return self::SUCCESS;
        }
        $lines = (function (): Generator {
            while (($line = fgets(STDIN)) !== false) {
                yield $line;
            }
        })();
        $this->line((string) $forgotten->again($lines));

        return self::SUCCESS;
    }
}
