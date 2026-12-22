<?php

namespace App\Modules\BigListings\Support;

use App\Support\BanglaInput;

/**
 * M15.14 The registration number of a vehicle: kept whole and encrypted, for
 * the seller's own proof, and shown nowhere but with its last part covered
 * ("ঢাকা মেট্রো-গ ••-••••"). Added by hand (batch 17).
 */
final class Registration
{
    private const COVER = '••-••••';

    /** What pages may print: the words before the first digit. */
    public static function shown(string $number): string
    {
        $words = trim((string) preg_replace('/\d.*$/us', '', (string) BanglaInput::digits($number)), " \t\n-–.:/");

        return trim(mb_substr($words, 0, 40).' '.self::COVER);
    }

    /** Whether a text gives the number away, with other digits or signs between too. */
    public static function isIn(?string $number, string $text): bool
    {
        $clean = fn (string $s) => (string) preg_replace('/[\s\-–—.\/:_]+/u', '', (string) BanglaInput::digits($s));
        $digits = (string) preg_replace('/\D+/', '', (string) BanglaInput::digits((string) $number));

        // Fewer than four digits is no number of a vehicle, and would be found in any price.
        return strlen($digits) >= 4 && str_contains($clean($text), $digits);
    }
}
