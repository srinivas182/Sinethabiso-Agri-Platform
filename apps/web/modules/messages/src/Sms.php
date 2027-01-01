<?php

namespace Modules\Messages;

/** How many SMS one text costs. */
final class Sms
{
    /** The letters that fit in a cheap SMS (GSM 03.38). One other letter makes the whole text cost more. */
    private const CHEAP = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    private const DOUBLE = '^{}\\[~]|€';

    public const MOST = 3;

    public static function cheap(string $text): bool
    {
        return self::dear($text) === [];
    }

    /** @return list<string> The letters that make it cost more */
    public static function dear(string $text): array
    {
        return array_values(array_unique(array_filter(mb_str_split($text), fn (string $one): bool => mb_strpos(self::CHEAP, $one) === false && mb_strpos(self::DOUBLE, $one) === false)));
    }

    /** Phones write curly signs by themselves, and one of them would make each SMS cost more. */
    public static function clean(string $text): string
    {
        return trim((string) preg_replace('/[ \t]+/u', ' ', strtr($text, ['’' => "'", '‘' => "'", '“' => '"', '”' => '"', '–' => '-', '—' => '-', '…' => '...', "\u{00A0}" => ' ', "\r" => ''])));
    }

    public static function parts(string $text): int
    {
        if (! self::cheap($text)) {
            $length = (int) (strlen(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')) / 2);

            return $length <= 70 ? 1 : (int) ceil($length / 67);
        }
        $length = mb_strlen($text) + count(array_filter(mb_str_split($text), fn (string $one): bool => mb_strpos(self::DOUBLE, $one) !== false));

        return $length <= 160 ? 1 : (int) ceil($length / 153);
    }
}
