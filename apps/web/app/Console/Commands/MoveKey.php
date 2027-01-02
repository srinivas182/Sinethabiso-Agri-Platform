<?php

namespace App\Console\Commands;

use App\Platform\History\History;
use App\Platform\Safety\KeyParts;
use App\Platform\Settings\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** After the main key was changed: locks everything again with the new one. The caretaker runs it, while nobody works. */
class MoveKey extends Command
{
    protected $signature = 'tshala:key {what=move : ready, or move}';

    protected $description = 'For the caretaker: lock everything again with the new main key. The old one stands in APP_PREVIOUS_KEYS';

    public function handle(KeyParts $parts, History $history, Settings $settings): int
    {
        $waits = $parts->reasonsToWait();
        foreach ($waits as $one) {
            $this->error($one);
        }
        if ($waits !== []) {
            return self::FAILURE;
        }
        if ($this->argument('what') === 'ready') {
            $this->line('Ready');

            return self::SUCCESS;
        }
        $keys = array_values(array_filter((array) config('app.previous_keys')));
        $new = (string) config('app.key');
        if (count($keys) !== 1 || $keys[0] === $new) {
            $this->error('Put the new key in APP_KEY, and only the old one in APP_PREVIOUS_KEYS.');

            return self::FAILURE;
        }
        $done = $parts->move($keys[0], $new);
        $broken = array_sum(array_column($done, 1));
        DB::transaction(function () use ($history, $settings, $done, $broken): void {
            $history->record('key.changed', 'settings', 'key', 'the main key', after: ['made again' => array_sum(array_column($done, 0)), 'could not be read' => $broken]);
            $settings->put('key.changed-at', now()->toIso8601String());
        });
        foreach ($done as $name => [$moved, $wrong]) {
            $this->line("{$name}: {$moved}".($wrong > 0 ? ", and {$wrong} could not be read" : ''));
        }

        // What could not be read was broken before. The old key may still go, but a person must know it.
        return $broken === 0 ? self::SUCCESS : 3;
    }
}
