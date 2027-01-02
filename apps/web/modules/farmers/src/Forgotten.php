<?php

namespace Modules\Farmers;

use App\Platform\History\History;
use App\Platform\Privacy\PersonData;
use Illuminate\Support\Facades\DB;

/** Who was forgotten stays forgotten, also when a backup comes back. */
class Forgotten
{
    public function __construct(private readonly PersonData $data, private readonly History $history) {}

    /**
     * A backup knows people who were forgotten later. After it comes back they are forgotten again.
     *
     * @param  iterable<string>  $ids
     */
    public function again(iterable $ids): int
    {
        $n = 0;
        foreach ($ids as $line) {
            $id = trim($line);
            if (! preg_match('/^[0-9a-f-]{36}$/', $id)) {
                continue;
            }
            $n += (int) DB::transaction(function () use ($id): bool {
                // Gone already, or not born yet in this backup.
                if (! DB::table('farmers')->where('id', $id)->where('name', '<>', Farmer::FORGOTTEN)->lockForUpdate()->exists()) {
                    return false;
                }
                $this->data->erase($id);

                return true;
            });
        }
        if ($n > 0) {
            $this->history->record('privacy.again', 'privacy', 'restore', (string) $n);
        }

        return $n;
    }
}
