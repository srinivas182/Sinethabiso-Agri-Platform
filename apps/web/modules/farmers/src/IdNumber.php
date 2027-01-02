<?php

namespace Modules\Farmers;

/** A South African ID number has 13 digits, and the last one proves the others. A passport has letters too. */
final class IdNumber
{
    public static function clean(string $text): ?string
    {
        $number = strtoupper((string) preg_replace('/[\s-]/', '', $text));
        if (preg_match('/^\d{13}$/', $number)) {
            return self::adds($number) ? $number : null;
        }

        return preg_match('/^(?=.*[A-Z])[A-Z0-9]{6,12}$/', $number) ? $number : null;
    }

    /** The same number always gives the same hash, so doubles are found without reading any number. */
    public static function hash(string $number, ?string $key = null): string
    {
        return hash_hmac('sha256', 'id-number:'.$number, $key ?? (string) config('app.key'));
    }

    private static function adds(string $digits): bool
    {
        $sum = 0;
        foreach (array_reverse(str_split($digits)) as $place => $digit) {
            $value = (int) $digit * ($place % 2 === 1 ? 2 : 1);
            $sum += $value > 9 ? $value - 9 : $value;
        }

        return $sum % 10 === 0;
    }
}
