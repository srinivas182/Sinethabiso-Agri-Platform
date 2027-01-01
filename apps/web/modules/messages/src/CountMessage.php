<?php

namespace Modules\Messages;

use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Kept counts: a thousand phones that report at once count one time, a few seconds later. */
class CountMessage implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 120;

    public function __construct(private readonly string $message) {}

    public function uniqueId(): string
    {
        return $this->message;
    }

    public function handle(): void
    {
        $message = Message::find($this->message);
        if ($message === null) {
            return;
        }
        $rows = DB::table('message_lines')->where('message_id', $message->id)->where('day', $message->day->toDateString())->groupBy('state')->selectRaw('state, count(*) AS n, sum(parts) AS parts')->get()->keyBy('state');
        $counts = $rows->map(fn (object $one): int => (int) $one->n)->all();
        $counts['parts'] = (int) $rows->only(['sent', 'arrived', 'failed'])->sum('parts');
        // Written in one piece, so that the mark "broken" of another job stays.
        DB::update("UPDATE messages SET counts = (CASE WHEN jsonb_exists(counts, 'broken') THEN '{\"broken\": 1}'::jsonb ELSE '{}'::jsonb END) || ?::jsonb, parts = CASE WHEN state = 'done' THEN ? ELSE parts END WHERE id = ?", [json_encode($counts), $counts['parts'], $message->id]);
    }
}
