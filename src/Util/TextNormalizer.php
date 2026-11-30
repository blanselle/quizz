<?php

namespace App\Util;

/**
 * Normalises text so that a quote can be looked up in a document regardless of case,
 * accents, punctuation and spacing.
 */
final class TextNormalizer
{
    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text);

        $withoutAccents = \Transliterator::create('NFD; [:Nonspacing Mark:] Remove; NFC')?->transliterate($text);
        $text = \is_string($withoutAccents) ? $withoutAccents : $text;

        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    public static function contains(string $haystack, string $needle): bool
    {
        $needle = self::normalize($needle);

        return '' !== $needle && str_contains(' '.self::normalize($haystack).' ', ' '.$needle.' ');
    }
}
