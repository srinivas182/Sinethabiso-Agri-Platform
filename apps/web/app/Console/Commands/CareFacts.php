<?php

namespace App\Console\Commands;

use App\Platform\Care\Care;
use Illuminate\Console\Command;

class CareFacts extends Command
{
    protected $signature = 'tshala:facts';

    protected $description = 'For the caretaker: version, modules, if the parts work, and if an update may come now';

    public function handle(Care $care): int
    {
        $this->line((string) json_encode($care->facts()));

        return self::SUCCESS;
    }
}
