<?php

namespace App\Platform\Brand;

/** Small sums with colours, so that words stay readable in the colours of any customer. */
final class Colour
{
    public static function contrast(string $one, string $two): float
    {
        $light = [self::light($one), self::light($two)];

        return (max($light) + 0.05) / (min($light) + 0.05);
    }

    /** The better of white and our dark text on this colour. */
    public static function textOn(string $colour): string
    {
        return self::contrast($colour, '#FFFFFF') >= self::contrast($colour, '#14281E') ? '#FFFFFF' : '#14281E';
    }

    public static function darker(string $colour, float $part = 0.25): string
    {
        return '#'.implode('', array_map(
            fn (int $value) => sprintf('%02X', (int) round($value * (1 - $part))), self::parts($colour),
        ));
    }

    private static function light(string $colour): float
    {
        [$r, $g, $b] = array_map(function (int $value): float {
            $value /= 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, self::parts($colour));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /** @return array{int, int, int} */
    private static function parts(string $colour): array
    {
        return [(int) hexdec(substr($colour, 1, 2)), (int) hexdec(substr($colour, 3, 2)), (int) hexdec(substr($colour, 5, 2))];
    }
}
