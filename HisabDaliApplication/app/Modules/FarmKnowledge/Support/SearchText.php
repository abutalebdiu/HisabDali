<?php

namespace App\Modules\FarmKnowledge\Support;

use Normalizer;

/** M27.03 Words made alike for the search: small letters, one way of writing য়, ড়, ঢ়, English digits, no signs between. Added by hand (batch 25). */
final class SearchText
{
    private const SAME = [
        "\u{09DF}" => "\u{09AF}\u{09BC}", "\u{09DC}" => "\u{09A1}\u{09BC}", "\u{09DD}" => "\u{09A2}\u{09BC}",
        '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
        "\u{200C}" => '', "\u{200D}" => '',
    ];

    public static function of(?string $text): string
    {
        $text = (string) $text;
        $text = class_exists(Normalizer::class) ? (Normalizer::normalize($text) ?: $text) : $text;
        $text = strtr(mb_strtolower($text), self::SAME);

        return trim((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', $text));
    }

    /** At most six words of what somebody typed. @return list<string> */
    public static function words(?string $term): array
    {
        $text = self::of(mb_substr((string) $term, 0, 100));

        return $text === '' ? [] : array_slice(array_values(array_unique(explode(' ', $text))), 0, 6);
    }
}
