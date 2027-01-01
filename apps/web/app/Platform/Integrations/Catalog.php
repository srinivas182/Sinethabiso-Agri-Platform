<?php

namespace App\Platform\Integrations;

use App\Platform\Integrations\Testers\AnthropicTester;
use App\Platform\Integrations\Testers\BrevoTester;
use App\Platform\Integrations\Testers\BulkSmsTester;
use App\Platform\Integrations\Testers\KindwiseTester;
use App\Platform\Integrations\Testers\OpenWeatherTester;
use App\Platform\Integrations\Testers\PaystackTester;
use App\Platform\Integrations\Testers\TwilioTester;
use App\Platform\Integrations\Testers\WhatsAppTester;

/** The list of outside services. A service without a tester is shown as "comes later". */
class Catalog
{
    /** @var array<string, Provider>|null */
    private ?array $providers = null;

    /** @return array<string, Provider> */
    public function all(): array
    {
        if ($this->providers === null) {
            $this->providers = [];
            foreach ($this->list() as $provider) {
                $this->providers[$provider->key] = $provider;
            }
        }

        return $this->providers;
    }

    public function find(string $key): ?Provider
    {
        return $this->all()[$key] ?? null;
    }

    /** @return list<Provider> */
    private function list(): array
    {
        return [
            new Provider('whatsapp', 'WhatsApp', 'Messages', 'Slips, reminders and voice notes for farmers.', 'message-circle', [
                self::field('phone_number_id', 'Phone number ID', 'In Meta for Developers, under WhatsApp, API setup.'),
                self::field('access_token', 'Access token', 'Use a permanent token of a system user.', true),
            ], WhatsAppTester::class),
            new Provider('bulksms', 'BulkSMS', 'Messages', 'SMS for phones without internet.', 'message-square', [
                self::field('token_id', 'Token ID', 'In BulkSMS, under Settings, API tokens.'),
                self::field('token_secret', 'Token secret', 'Shown only one time, when you make the token.', true),
            ], BulkSmsTester::class),
            new Provider('twilio', 'Twilio', 'Messages', 'Voice calls that read a message aloud.', 'phone-call', [
                self::field('account_sid', 'Account SID', 'On the first page of the Twilio console. It starts with AC.'),
                self::field('auth_token', 'Auth token', 'Next to the Account SID.', true),
            ], TwilioTester::class),
            new Provider('brevo', 'Brevo', 'Messages', 'Email for managers, buyers and reports.', 'mail', [
                self::field('api_key', 'API key', 'In Brevo, under SMTP and API, API keys.', true),
                self::field('sender', 'Sender address', 'The email address that letters come from. Confirm it in Brevo first, under Senders.'),
            ], BrevoTester::class),
            new Provider('moya', 'MoyaApp', 'Messages', 'Messages that cost the farmer no data.', 'message-circle-heart', sprint: 12),
            new Provider('paystack', 'Paystack', 'Money', 'Buyers pay by card or transfer.', 'credit-card', [
                self::field('secret_key', 'Secret key', 'In Paystack, under Settings, API keys. Start with the test key.', true),
            ], PaystackTester::class),
            new Provider('payouts', 'Farmer payouts', 'Money', 'A licensed provider pays the farmers.', 'banknote', sprint: 15),
            new Provider('sage', 'Sage', 'Money', 'Sends the totals to your accounts.', 'calculator', sprint: 16),
            new Provider('xero', 'Xero', 'Money', 'Sends the totals to your accounts.', 'calculator', sprint: 16),
            new Provider('openweather', 'OpenWeather', 'Farm', 'Rain, heat and frost for each field.', 'cloud-sun', [
                self::field('api_key', 'API key', 'In OpenWeather, under My API keys. A new key needs up to two hours.', true),
            ], OpenWeatherTester::class),
            new Provider('kindwise', 'Kindwise crop.health', 'Farm', 'Looks at photos of sick plants. An officer checks each answer.', 'scan-eye', [
                self::field('api_key', 'API key', 'In the Kindwise admin panel, under API keys. Choose the service crop.health.', true),
            ], KindwiseTester::class),
            new Provider('anthropic', 'Claude', 'Farm', 'Answers questions by voice or text.', 'sparkles', [
                self::field('api_key', 'API key', 'In the Claude Console, under API keys.', true),
            ], AnthropicTester::class),
        ];
    }

    /** @return array{name: string, label: string, help: string, secret: bool} */
    private static function field(string $name, string $label, string $help, bool $secret = false): array
    {
        return compact('name', 'label', 'help', 'secret');
    }
}
