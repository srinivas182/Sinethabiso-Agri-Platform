<?php

namespace Modules\Privacy;

use App\Platform\Integrations\Catalog;
use App\Platform\Integrations\Connection;

/** Who else gets something, and what. A new service without a line here fails a test. */
class Outside
{
    /** service => [what it gets, what it is for, where it is, as far as we know] */
    public const GETS = [
        'whatsapp' => ['Phone number and the words of a message', 'To send messages', 'Meta, outside South Africa'],
        'bulksms' => ['Phone number and the words of an SMS', 'To send SMS', 'BulkSMS, South Africa'],
        'twilio' => ['Phone number and the words that are read aloud', 'To call people', 'Twilio, outside South Africa'],
        'brevo' => ['Email address, name and the words of a letter', 'To send email to staff and buyers', 'Brevo, European Union'],
        'moya' => ['Phone number and the words of a message', 'To send messages without data costs', 'MoyaApp, South Africa'],
        'paystack' => ['Name, email and the amount of a buyer', 'To take money of buyers', 'Paystack'],
        'payouts' => ['Name, account and amount of a farmer', 'To pay farmers', 'The service that the customer chooses'],
        'sage' => ['Totals, and never a farmer', 'For the accounts', 'Sage'],
        'xero' => ['Totals, and never a farmer', 'For the accounts', 'Xero, outside South Africa'],
        'openweather' => ['The place of a ward, and never of a farm', 'For the weather', 'OpenWeather, outside South Africa'],
        'kindwise' => ['The photo of a plant. No name, no place', 'For ideas about sick plants', 'Kindwise, European Union'],
        'anthropic' => ['The words of a question. Long numbers and the names that we find are taken out', 'To choose the right sentence of a lesson', 'Anthropic, United States'],
    ];

    public function __construct(private readonly Catalog $catalog) {}

    /** @return list<array<string, mixed>> Only what is connected now, and the speech service of the phone, which we do not choose */
    public function now(bool $all = false): array
    {
        $on = Connection::query()->where('status', 'works')->pluck('provider')->flip();
        $list = [];
        foreach ($this->catalog->all() as $key => $provider) {
            if ($all || isset($on[$key])) {
                [$gets, $for, $where] = self::GETS[$key] ?? ['We did not write this down yet', $provider->name, ''];
                $list[] = ['key' => $key, 'name' => $provider->name, 'gets' => $gets, 'for' => $for, 'where' => $where, 'on' => isset($on[$key])];
            }
        }
        $list[] = ['key' => 'speech', 'name' => 'The speech service of your phone', 'gets' => 'Your voice, when you press the microphone', 'for' => 'To turn speech into words', 'where' => 'The company that made the phone or the browser. We get only the words', 'on' => true];

        return $list;
    }
}
