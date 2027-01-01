<?php

namespace Modules\Messages;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class BulkSms implements Post
{
    private const URL = 'https://api.bulksms.com/v1';

    /** @param array<string, string> $keys */
    public function __construct(private readonly array $keys) {}

    /** What the service calls a state => what we call it */
    public static function state(string $type): string
    {
        return match ($type) {
            'DELIVERED' => 'arrived',
            'FAILED' => 'failed',
            default => 'sent',
        };
    }

    public function send(array $texts, int $once): array
    {
        $response = $this->call('/messages?deduplication-id='.$once, array_map(fn (array $one): array => [
            // "Repliable": a farmer can answer STOP without paying for a special number.
            'from' => ['type' => 'REPLIABLE'], 'to' => $one['to'], 'body' => $one['words'], 'encoding' => Sms::cheap($one['words']) ? 'TEXT' : 'UNICODE', 'longMessageMaxParts' => Sms::MOST,
        ], $texts));
        $all = [];
        foreach ((array) $response->json() as $one) {
            $phone = preg_replace('/\D/', '', (string) ($one['to'] ?? ''));
            if ($phone !== '' && isset($one['id'])) {
                $all['+'.$phone] = ['id' => (string) $one['id'], 'state' => self::state((string) ($one['status']['type'] ?? ''))];
            }
        }

        return $all;
    }

    public function listen(string $url): void
    {
        foreach (['SENT', 'RECEIVED'] as $what) {
            $this->call('/webhooks', ['name' => config('app.name').' '.strtolower($what), 'url' => $url, 'triggerScope' => $what, 'invokeOption' => 'MANY', 'onWebApp' => true, 'active' => true]);
        }
    }

    /** @param array<mixed> $data */
    private function call(string $path, array $data): Response
    {
        try {
            $response = Http::withBasicAuth($this->keys['token_id'], $this->keys['token_secret'])->connectTimeout(5)->timeout(40)->withoutRedirecting()->acceptJson()->post(self::URL.$path, $data);
        } catch (ConnectionException) {
            throw new CannotSend('BulkSMS did not answer.', again: true);
        }

        return match (true) {
            $response->successful() => $response,
            $response->status() === 401 => throw new CannotSend('BulkSMS does not accept our key. Tell the person who manages the integrations.'),
            $response->status() === 403 => throw new CannotSend('There is no credit left at BulkSMS, or it does not allow this.'),
            $response->status() === 429, $response->serverError() => throw new CannotSend('BulkSMS is busy.', again: true),
            default => throw new CannotSend('BulkSMS did not take this message.'),
        };
    }
}
