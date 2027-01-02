<?php

namespace Modules\Privacy;

use App\Platform\Privacy\PersonData;
use App\Platform\Settings\Settings;
use Modules\Farmers\Farmer;

/** Everything about one farmer, in plain words. */
class Paper
{
    public function __construct(private readonly PersonData $data, private readonly Settings $settings) {}

    /** @return array<string, mixed> */
    public function of(Farmer $farmer, int $most = 40): array
    {
        $parts = array_values(array_filter($this->data->of($farmer->id, $most), fn (array $one): bool => $one['lines'] !== []));

        return ['parts' => $parts, 'day' => today()->toDateString(), 'officer' => $this->officer()];
    }

    /** The whole file to take along: a text that every phone and computer opens. */
    public function file(Farmer $farmer): string
    {
        $officer = $this->officer();
        $text = "\u{FEFF}What we know about {$farmer->name}\r\nCard {$farmer->number}, made on ".today()->format('j F Y')."\r\n";
        foreach ($this->data->of($farmer->id) as $part) {
            if ($part['lines'] !== []) {
                $text .= "\r\n{$part['name']}\r\n".implode('', array_map(fn (string $line): string => "- {$line}\r\n", $part['lines'])).($part['more'] ? "- There is more. Ask the privacy officer for the rest.\r\n" : '');
            }
        }

        return $text."\r\nIs something wrong? Say it on your page My data, or to your field officer. It costs nothing.\r\n".($officer['name'] === null ? '' : "Privacy officer: {$officer['name']}, {$officer['contact']}\r\n").'Not happy with our answer? '.self::REGULATOR."\r\n";
    }

    public const REGULATOR = 'Information Regulator of South Africa, https://inforegulator.org.za';

    /** @return array{name: string|null, contact: string|null, registered: string|null} */
    public function officer(): array
    {
        return ['name' => null, 'contact' => null, 'registered' => null, ...(array) $this->settings->get('privacy.officer', [])];
    }
}
