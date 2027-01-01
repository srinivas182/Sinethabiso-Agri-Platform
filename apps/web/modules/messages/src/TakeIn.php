<?php

namespace Modules\Messages;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Modules\Farmers\Farmer;

/** What the service told us. It may come twice, and in any order. */
class TakeIn implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 1800];

    /** @param list<array{string, string, string, string}> $all */
    public function __construct(private readonly array $all) {}

    public function handle(Messages $messages): void
    {
        foreach ($this->all as [$what, $id, $one, $other]) {
            $what === 'in' ? $messages->heard($id, $one, $other) : $this->state($messages, $id, $one, $other);
        }
    }

    private function state(Messages $messages, string $id, string $type, string $why): void
    {
        $state = BulkSms::state($type);
        // "Sent" may come after "arrived". What arrived stays arrived.
        $lines = DB::table('message_lines')->where('service_id', $id)->where('day', '>', now()->subDays(14)->toDateString())->whereIn('state', $state === 'sent' ? ['waiting'] : ['waiting', 'sent'])->get(['id', 'day', 'message_id', 'farmer_id']);
        foreach ($lines as $line) {
            DB::table('message_lines')->where('id', $line->id)->where('day', $line->day)->update(['state' => $state]);
            CountMessage::dispatch($line->message_id)->delay(5);
            if ($state === 'failed' && $why === 'BLOCKED') {
                // She wrote STOP to the service itself.
                $farmer = Farmer::find($line->farmer_id);
                $messages->no($farmer === null ? [] : Farmer::query()->here()->where('phone', $farmer->phone)->limit(20)->get());
            }
        }
    }
}
