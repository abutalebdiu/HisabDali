<?php

namespace App\Support;

use Normalizer;

/**
 * Cleans what people type before it is validated (SRS Part 1 §3.0.9).
 *
 * - number(): BR-TXT-03, "৫০০", "500" and "১২,৫০০.৫" all become ASCII ("500", "12500.5").
 * - mobile(): BR-TXT-04, "০১৭১২-৩৪৫৬৭৮" becomes "+8801712345678".
 * - text():   BR-TXT-01, NFC, trimmed, single spaces, no zero-width spaces.
 *
 * Anything that is not a string is returned unchanged, so arrays, files
 * and nulls pass through and the validation rules decide about them.
 */
class BanglaInput
{
    /** Bangla (০-৯), Arabic-Indic (٠-٩) and Persian (۰-۹) digits mapped to ASCII. */
    private const DIGITS = [
        '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
        '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    /** Convert every Bangla digit in the text to ASCII and leave the rest as it is. */
    public static function digits(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return strtr($value, self::DIGITS);
    }

    /**
     * Normalise a typed number: Bangla digits to ASCII, thousands commas and
     * spaces removed. Something that still is not a number (for example
     * "১২a") is returned in its cleaned form, so the "numeric" rule rejects it.
     */
    public static function number(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = self::digits(self::stripInvisible($value));

        // Thousands separators: ASCII comma, Arabic comma (U+060C) and Arabic thousands mark (U+066C).
        $value = str_replace([',', '،', '٬'], '', $value);
        // Arabic decimal mark (U+066B) to ".".
        $value = str_replace('٫', '.', $value);
        // Ordinary and non-breaking spaces inside a number ("1 500").
        $value = preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $value) ?? $value;

        return $value;
    }

    /**
     * Normalise a Bangladeshi mobile number to "+8801XXXXXXXXX".
     * Accepts 01XXXXXXXXX, 8801XXXXXXXXX, +8801XXXXXXXXX and 008801XXXXXXXXX,
     * with spaces, hyphens, dots, brackets or Bangla digits.
     * A value that cannot be read as a mobile number is returned with only
     * its digits and "+" kept, so the BdMobile rule rejects it.
     */
    public static function mobile(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = self::digits(self::stripInvisible($value));
        $value = preg_replace('/[\s\x{00A0}\-().]+/u', '', $value) ?? $value;

        if ($value === '') {
            return $value;
        }

        if (str_starts_with($value, '00880')) {
            $value = '+'.substr($value, 2);
        } elseif (str_starts_with($value, '880')) {
            $value = '+'.$value;
        } elseif (preg_match('/^01\d{9}$/', $value)) {
            $value = '+88'.$value;
        }

        return $value;
    }

    /**
     * Normalise free text: Unicode NFC, legacy khanda-ta (ত + ্ + ZWJ) to ৎ,
     * zero-width spaces removed (ZWJ and ZWNJ kept), runs of spaces collapsed, trimmed.
     * Digits are left as typed; text fields keep the user's own digits.
     */
    public static function text(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        if (class_exists(Normalizer::class)) {
            $value = Normalizer::normalize($value, Normalizer::FORM_C) ?: $value;
        }

        $value = str_replace("\u{09A4}\u{09CD}\u{200D}", "\u{09CE}", $value);
        $value = self::stripInvisible($value);
        $value = preg_replace('/[ \t\x{00A0}]+/u', ' ', $value) ?? $value;

        return trim($value);
    }

    /** Remove zero-width space (U+200B) and BOM (U+FEFF). ZWJ/ZWNJ are kept. */
    private static function stripInvisible(string $value): string
    {
        return str_replace(["\u{200B}", "\u{FEFF}"], '', $value);
    }
}
