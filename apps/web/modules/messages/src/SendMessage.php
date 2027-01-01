<?php

namespace Modules\Messages;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Farmers\Farmer;
use Throwable;

/**
 * Sends one batch and then calls itself for the next. A million phones are two thousand small jobs, and each can break and start again:
 * the lines are written down before they go out, and the service gets the same number for the same batch.
 */
class SendMessage implements ShouldQueue
{
    use Queueable;

    public const BATCH = 500;

    public int $tries = 6;

    public int $timeout = 90;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800, 3600];

    public function __construct(private readonly string $message) {}

    public function handle(Messages $messages, Hours $hours): void
    {
        $message = Message::with('area')->find($this->message);
        if ($message === null || ! in_array($message->state, ['ready', 'sending'], true)) {
            return;
        }
        $post = $messages->post();
        if ($post === null || $message->example !== $post instanceof ExamplePost) {
            $this->broken('SMS is not connected any more.');

            return;
        }
        if (! $message->urgent && ! $hours->open(now())) {
            self::dispatch($message->id)->delay($hours->next(now()));

            return;
        }
        if (! $this->nextBatch($messages, $message)) {
            $message->update(['state' => 'done', 'done_at' => now()]);
            CountMessage::dispatch($message->id);

            return;
        }
        try {
            $this->sendBatch($messages, $post, $message->refresh()->load('area'));
        } catch (CannotSend $problem) {
            if ($problem->again && $this->attempts() < $this->tries) {
                $this->release($this->backoff[$this->attempts() - 1] ?? 3600);

                return;
            }
            $this->broken($problem->getMessage());

            return;
        }
        CountMessage::dispatch($message->id);
        self::dispatch($message->id);
    }

    /** False: everybody has it. */
    private function nextBatch(Messages $messages, Message $message): bool
    {
        if (DB::table('message_lines')->where('message_id', $message->id)->where('day', $message->day->toDateString())->where('state', 'waiting')->exists()) {
            return true; // It broke between writing down and sending.
        }

        return DB::transaction(function () use ($messages, $message): bool {
            $message = Message::whereKey($message->id)->lockForUpdate()->with('area')->firstOrFail();
            if (! in_array($message->state, ['ready', 'sending'], true)) {
                return false;
            }
            $day = $message->day->toDateString();
            do {
                $people = $messages->audience($message->area, $message->farms, $message->about)->when($message->cursor !== null, fn ($query) => $query->where('farmers.id', '>', $message->cursor))
                    ->orderBy('farmers.id')->limit(self::BATCH)->get(['farmers.id', 'phone', 'language']);
                if ($people->isEmpty()) {
                    return false;
                }
                $hashes = $people->mapWithKeys(fn (Farmer $one): array => [$one->id => Messages::hash((string) $one->phone)]);
                // Nobody gets a message every day, also not when three offices write to the same family.
                $full = $message->urgent ? collect() : DB::table('message_lines')->whereIn('phone_hash', $hashes->values()->unique())->where('day', '>', now()->subWeek()->toDateString())->where('state', '!=', 'failed')
                    ->groupBy('phone_hash')->havingRaw('count(*) >= ?', [Messages::WEEK])->pluck('phone_hash')->flip();
                $message->batch++;
                $lines = [];
                foreach ($people as $one) {
                    $read = isset($message->texts[$one->language]) ? $one->language : 'en';
                    $lines[] = [
                        'id' => (string) str()->uuid7(), 'day' => $day, 'message_id' => $message->id, 'farmer_id' => $one->id, 'phone_hash' => $hashes[$one->id], 'language' => $read, 'batch' => $message->batch,
                        'parts' => Sms::parts($messages->whole($message->texts[$read], $read)), 'state' => isset($full[$hashes[$one->id]]) ? 'full' : 'waiting', 'created_at' => now(),
                    ];
                }
                DB::table('message_lines')->insertOrIgnore($lines);
                $message->cursor = $people->last()->id;
                $message->state = 'sending';
                $message->save();
                $waits = DB::table('message_lines')->where('message_id', $message->id)->where('day', $day)->where('state', 'waiting')->exists();
            } while (! $waits);

            return true;
        });
    }

    private function sendBatch(Messages $messages, Post $post, Message $message): void
    {
        $lines = fn () => DB::table('message_lines')->where('message_id', $message->id)->where('day', $message->day->toDateString())->where('state', 'waiting');
        $rows = $lines()->orderBy('id')->get(['id', 'farmer_id', 'language', 'phone_hash']);
        // Asked again at this moment: somebody may have said no while the message was on its way.
        $people = $messages->audience($message->area, $message->farms, $message->about)->whereIn('farmers.id', $rows->pluck('farmer_id'))->get(['farmers.id', 'phone'])->keyBy('id');
        $texts = $ids = [];
        foreach ($rows as $row) {
            $phone = $people[$row->farmer_id]->phone ?? null;
            if ($phone === null || Messages::hash($phone) !== $row->phone_hash) {
                $ids['gone'][] = $row->id;

                continue;
            }
            $texts[$row->language]['words'] ??= $messages->whole($message->texts[$row->language], $row->language);
            $texts[$row->language]['to'][] = $phone;
        }
        $answers = $texts === [] ? [] : $post->send(array_values($texts), crc32($message->id.$message->batch) & 0x7FFFFFFF);
        $done = [];
        foreach ($rows as $row) {
            $answer = $answers[$people[$row->farmer_id]->phone ?? ''] ?? null;
            if (! in_array($row->id, $ids['gone'] ?? [], true)) {
                $done[] = [$row->id, $answer['state'] ?? 'failed', $answer['id'] ?? null];
            }
        }
        if (isset($ids['gone'])) {
            $lines()->whereIn('id', $ids['gone'])->update(['state' => 'no']);
        }
        if ($done !== []) {
            DB::update('UPDATE message_lines SET state = new.state, service_id = new.service_id FROM (VALUES '.implode(',', array_fill(0, count($done), '(?::uuid, ?, ?)')).') AS new (id, state, service_id) WHERE message_lines.id = new.id AND message_lines.day = ?', [...array_merge(...$done), $message->day->toDateString()]);
        }
    }

    public function failed(?Throwable $problem): void
    {
        Log::error('A batch of messages broke', ['message' => $this->message, 'problem' => $problem === null ? null : $problem::class]);
        $this->broken('Something went wrong on our side.');
    }

    private function broken(string $why): void
    {
        $message = Message::find($this->message);
        if ($message !== null && in_array($message->state, ['ready', 'sending'], true)) {
            $message->update(['state' => 'stopped', 'why' => $why, 'counts' => [...$message->counts, 'broken' => 1]]);
            CountMessage::dispatch($message->id);
        }
    }
}
