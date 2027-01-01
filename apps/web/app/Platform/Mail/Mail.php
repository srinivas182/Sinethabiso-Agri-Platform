<?php

namespace App\Platform\Mail;

use App\Platform\Brand\Brand;
use App\Platform\Integrations\Connection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** One letter by email, through Brevo. Called from the queue only. */
class Mail
{
    public function __construct(private readonly Brand $brand) {}

    public function ready(): bool
    {
        return $this->keys() !== null;
    }

    /** @return array<string, string>|null */
    private function keys(): ?array
    {
        $keys = Connection::query()->where('provider', 'brevo')->where('status', 'works')->first()?->credentials;

        return isset($keys['api_key'], $keys['sender']) ? $keys : null;
    }

    public function send(string $to, string $name, string $title, string $html, string $text): void
    {
        $keys = $this->keys() ?? throw new RuntimeException('Email is not connected.');
        try {
            Http::withHeaders(['api-key' => $keys['api_key']])->connectTimeout(5)->timeout(20)->withoutRedirecting()->acceptJson()->post('https://api.brevo.com/v3/smtp/email', [
                'sender' => ['name' => $this->brand->get()['name'], 'email' => $keys['sender']], 'to' => [['email' => $to, 'name' => $name]], 'subject' => $title, 'htmlContent' => $html, 'textContent' => $text,
            ])->throw();
        } catch (ConnectionException) {
            throw new RuntimeException('Brevo did not answer.');
        }
    }
}
