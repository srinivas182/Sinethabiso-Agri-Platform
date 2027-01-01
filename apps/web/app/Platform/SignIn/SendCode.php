<?php

namespace App\Platform\SignIn;

use App\Platform\Integrations\Connection;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

/** The code is encrypted while it waits in the queue, and never written to a log. */
class SendCode implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(private readonly string $phone, private readonly string $code) {}

    public static function canSend(): bool
    {
        return Connection::where('provider', 'bulksms')->where('status', 'works')->exists();
    }

    public function handle(): void
    {
        $keys = Connection::where('provider', 'bulksms')->where('status', 'works')->first()?->credentials;
        if ($keys === null) {
            return;
        }
        Http::withBasicAuth($keys['token_id'], $keys['token_secret'])->timeout(10)->connectTimeout(5)
            ->post('https://api.bulksms.com/v1/messages', [
                'to' => $this->phone,
                // The last line lets a phone fill in the code by itself, only on our own address.
                'body' => config('app.name').": {$this->code}\nNever tell anybody these numbers.\n\n@".parse_url((string) config('app.url'), PHP_URL_HOST)." #{$this->code}",
            ])->throw();
    }
}
