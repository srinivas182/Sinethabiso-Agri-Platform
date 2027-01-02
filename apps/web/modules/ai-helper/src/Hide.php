<?php

namespace Modules\AiHelper;

/** Takes people out of a question before it leaves our house. A name in small letters can still slip through, and the page says so. */
class Hide
{
    /** Long numbers are never kept, not even by us: an ID, a bank account, a phone. */
    public static function numbers(string $words): string
    {
        return (string) preg_replace('/\+?\d(?:[\s\-.]?\d){6,}/u', '[number]', $words);
    }

    public static function people(string $words, Finder $finder, string ...$names): string
    {
        $words = (string) preg_replace('/[^\s@]+@[^\s@]+/u', '[mail]', self::numbers($words));
        foreach ($names as $name) {
            foreach (preg_split('/\s+/u', $name) ?: [] as $part) {
                if (mb_strlen($part) > 2 && ! $finder->knows($part)) {
                    $words = (string) preg_replace('/(?<!\p{L})'.preg_quote($part, '/').'(?!\p{L})/iu', '[name]', $words);
                }
            }
        }

        // A big letter in the middle of a sentence, and a word that no lesson knows.
        return (string) preg_replace_callback('/(?<=[\p{L}\p{N},] )\p{Lu}[\p{Ll}\'-]+/u', fn (array $one): string => $finder->knows($one[0]) ? $one[0] : '[name]', $words);
    }
}
