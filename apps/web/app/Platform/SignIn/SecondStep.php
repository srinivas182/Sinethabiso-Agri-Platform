<?php

namespace App\Platform\SignIn;

use App\Models\User;
use App\Platform\History\History;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** A number from an app on the phone of the person. It works without network, and a SIM swap does not help a thief. */
class SecondStep
{
    public function __construct(private readonly Google2FA $codes, private readonly History $history) {}

    public function newSecret(): string
    {
        return $this->codes->generateSecretKey(32);
    }

    public function picture(User $person, string $secret): string
    {
        $address = $this->codes->getQRCodeUrl((string) config('app.name'), $person->email ?? $person->phone ?? $person->name, $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(240, 1), new SvgImageBackEnd)))->writeString($address);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public function fits(string $secret, string $code): bool
    {
        return (bool) $this->codes->verifyKey($secret, $code, 1);
    }

    /** @return list<string> Spare codes, shown one time */
    public function turnOn(User $person, string $secret): array
    {
        $spare = array_map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, 8));
        DB::transaction(function () use ($person, $secret, $spare): void {
            $person->forceFill([
                'second_step_secret' => $secret,
                'second_step_at' => now(),
                'second_step_spare' => array_map(fn (string $code) => hash('sha256', $code), $spare),
            ])->save();
            $this->history->record('second-step.on', 'person', $person->id, $person->name, actor: $person);
        });

        return $spare;
    }

    public function turnOff(User $person, string $reason): void
    {
        DB::transaction(function () use ($person, $reason): void {
            $person->forceFill(['second_step_secret' => null, 'second_step_at' => null, 'second_step_spare' => null, 'signed_out_at' => now()])->save();
            $this->history->record('second-step.off', 'person', $person->id, $person->name, reason: $reason);
        });
    }

    public function check(User $person, string $code): bool
    {
        $code = Str::lower(trim($code));
        if (preg_match('/^[0-9 ]{6,7}$/', $code)) {
            $code = str_replace(' ', '', $code);

            return $person->second_step_secret !== null
                && $this->fits($person->second_step_secret, $code)
                // Each number works once, also when somebody looked over the shoulder.
                && Cache::add("second-step-used:{$person->id}:{$code}", true, 120);
        }

        return DB::transaction(function () use ($person, $code): bool {
            $fresh = User::whereKey($person->id)->lockForUpdate()->firstOrFail();
            $left = array_values(array_diff($fresh->second_step_spare ?? [], [hash('sha256', $code)]));
            if (count($left) === count($fresh->second_step_spare ?? [])) {
                return false;
            }
            $fresh->forceFill(['second_step_spare' => $left])->save();
            $this->history->record('second-step.spare-used', 'person', $fresh->id, $fresh->name, actor: $fresh);

            return true;
        });
    }
}
