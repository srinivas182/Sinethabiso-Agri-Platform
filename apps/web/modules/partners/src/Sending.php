<?php

namespace Modules\Partners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Tells one partner. When nobody answers we try again, later and later, for about three days. */
class Sending implements ShouldQueue
{
    use Queueable;

    /** Minutes until the next try. */
    public const WAITS = [1, 5, 30, 120, 720, 1440, 1440];

    /** So many messages in a row without an answer: then we stop and tell the office. */
    public const PATIENCE = 20;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(private readonly string $id) {}

    public function handle(Address $address): void
    {
        // Only one worker takes a message. The next try is written down before we send, so a crash repeats and never forgets.
        $send = DB::transaction(function (): ?Send {
            $one = Send::query()->with('hook.partner')->whereKey($this->id)->lockForUpdate()->first();
            if ($one === null || $one->next_at === null || $one->next_at->isFuture()) {
                return null;
            }
            if ($one->hook->off_at !== null || $one->hook->partner->stopped_at !== null) {
                $one->update(['next_at' => null, 'answer' => 'Messages are switched off']);

                return null;
            }
            $one->update(['tries' => $one->tries + 1, 'next_at' => isset(self::WAITS[$one->tries]) ? now()->addMinutes(self::WAITS[$one->tries]) : null]);

            return $one;
        });
        if ($send === null) {
            return;
        }
        [$ok, $said] = $this->knock($send, $address);
        DB::transaction(function () use ($send, $ok, $said): void {
            $send->update(['answer' => $said, ...($ok ? ['done_at' => now(), 'next_at' => null] : [])]);
            $hook = Hook::query()->whereKey($send->hook_id)->lockForUpdate()->first();
            if ($ok) {
                $hook?->update(['fails' => 0]);
            } elseif ($send->next_at === null && $hook !== null) {
                $hook->update(['fails' => $hook->fails + 1, ...($hook->fails + 1 >= self::PATIENCE ? ['off_at' => now()] : [])]);
            }
        });
    }

    /** @return array{bool, string} */
    private function knock(Send $send, Address $address): array
    {
        try {
            $to = $address->mustBePublic($send->hook->url);
        } catch (Wrong $wrong) {
            return [false, $wrong->getMessage()];
        }
        $body = (string) json_encode(['id' => $send->id, 'step' => $send->step, 'at' => $send->created_at->toIso8601String(), 'data' => $send->body], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $now = (string) now()->getTimestamp();
        try {
            $answer = Http::connectTimeout(5)->timeout(10)->withoutRedirecting()
                // The name could point somewhere else a second later. So we go to the address that we looked at.
                ->withOptions(['curl' => [CURLOPT_RESOLVE => ["{$to['host']}:{$to['port']}:".(str_contains($to['ip'], ':') ? "[{$to['ip']}]" : $to['ip'])]], 'proxy' => ''])
                ->withHeaders(['Tshala-Id' => $send->id, 'Tshala-Time' => $now, 'Tshala-Signature' => self::sign($send->hook->secret, $now, $body)])
                ->withBody($body, 'application/json')->post($send->hook->url);
        } catch (ConnectionException) {
            return [false, 'Nobody answered'];
        }

        return [$answer->successful(), "Answer {$answer->status()}"];
    }

    public static function sign(string $secret, string $time, string $body): string
    {
        return hash_hmac('sha256', "{$time}.{$body}", $secret);
    }
}
