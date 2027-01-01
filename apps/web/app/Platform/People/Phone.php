<?php

namespace App\Platform\People;

/** One way to write a number: +27821234567. */
final class Phone
{
    public static function clean(string $text): ?string
    {
        $digits = (string) preg_replace('/[\s().-]/', '', $text);
        $country = (string) config('tshala.phone_country');
        if (str_starts_with($digits, '00')) {
            $digits = '+'.substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = '+'.$country.substr($digits, 1);
        } elseif (! str_starts_with($digits, '+')) {
            $digits = str_starts_with($digits, $country) && strlen($digits) > 9 ? '+'.$digits : '';
        }
        if (! preg_match('/^\+[1-9][0-9]{7,14}$/', $digits)) {
            return null;
        }

        // A South African number has nine digits after +27.
        return str_starts_with($digits, '+27') && strlen($digits) !== 12 ? null : $digits;
    }

    /** +27 82 *** 4567 */
    public static function hidden(string $phone): string
    {
        // Spaces that do not break, so the number stays on one line.
        return implode("\u{00A0}", [substr($phone, 0, 3), substr($phone, 3, 2), '***', substr($phone, -4)]);
    }
}
