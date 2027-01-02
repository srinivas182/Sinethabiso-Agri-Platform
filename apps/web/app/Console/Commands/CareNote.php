<?php

namespace App\Console\Commands;

use App\Platform\Care\Care;
use Illuminate\Console\Command;

class CareNote extends Command
{
    protected $signature = 'tshala:note';

    protected $description = 'For the caretaker: write down what it did. JSON comes in through the standard input';

    public function handle(Care $care): int
    {
        $note = json_decode((string) stream_get_contents(STDIN, 65536), true);
        if (! is_array($note)) {
            $this->error('This is no JSON.');

            return self::FAILURE;
        }
        $care->note($note);

        return self::SUCCESS;
    }
}
