<?php

namespace App\Modules\Sellers\Support;

use App\Support\BanglaInput;

/**
 * M24.05 Finds a blocked word in a product's name or description. Added by
 * hand (batch 10). Plain PHP.
 *
 * Only whole words match, so "মদ" does not stop "মদিনা" and "gun" does not
 * stop "gunny bag". A Bangla word still matches with a common ending
 * ("পিস্তলের", "পিস্তলটা"), an English one with a plural s. Spaces and
 * hyphens inside a term match each other. Bangla and English digits, both
 * ways of writing য়, ড়, ঢ় and capital letters make no difference.
 */
final class WordMatch
{
    private const BN_ENDINGS = 'গুলোর|গুলো|গুলি|দের|টির|টার|টি|টা|তে|কে|েই|ের|র|ে|ও|ই|সহ';

    /** "পিস্তল, বন্দুক; pistol" and new lines → the terms, cleaned and once each. @return list<string> */
    public static function split(string $text): array
    {
        $parts = preg_split('/[,;\n\r،]+/u', $text) ?: [];

        return array_values(array_unique(array_filter(array_map(fn ($p) => self::clean($p), $parts), fn ($p) => $p !== '')));
    }

    /**
     * The first term found in the text, or null.
     *
     * @param  list<string>  $terms
     */
    public static function find(string $text, array $terms): ?string
    {
        $text = self::clean($text);

        if ($text === '') {
            return null;
        }

        foreach ($terms as $term) {
            $term = self::clean($term);

            if ($term !== '' && preg_match(self::pattern($term), $text) === 1) {
                return $term;
            }
        }

        return null;
    }

    public static function clean(string $value): string
    {
        // NFC keeps nukta letters in two parts, so both spellings end up the same.
        $value = (string) BanglaInput::digits((string) BanglaInput::text($value));
        // ZWJ and ZWNJ only change how a word is drawn.
        $value = str_replace(["\u{200C}", "\u{200D}"], '', $value);

        return trim(mb_strtolower((string) preg_replace('/\s+/u', ' ', $value)));
    }

    private static function pattern(string $term): string
    {
        $words = array_map(fn ($w) => preg_quote($w, '/'), preg_split('/[\s\-]+/u', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [$term]);
        $ending = preg_match('/\p{Bengali}$/u', $term) === 1 ? '(?:'.self::BN_ENDINGS.')?' : '(?:s|es)?';

        return '/(?<![\p{L}\p{M}\p{N}])'.implode('[\s\-]+', $words).$ending.'(?![\p{L}\p{M}\p{N}])/u';
    }
}
