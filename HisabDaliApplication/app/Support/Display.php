<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Shows stored values the way the reader expects: in Bangla digits when the
 * page is in Bangla (SRS Part 1 §3.0.9, FR-UI-11). Values are always stored
 * with English digits; only the screen changes.
 */
class Display
{
    private const BN = ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'];

    /** "1250.50" stays as it is in English and becomes "১২৫০.৫০" in Bangla. */
    public static function number(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return self::digits((string) $value);
    }

    /**
     * Money with the taka sign and South Asian grouping (BR-NUM-04):
     * 1250000.5 becomes "৳১২,৫০,০০০.৫০" in Bangla and "৳12,50,000.50" in English.
     * The sign is dropped; callers say পাবো or দেবো.
     */
    public static function money(mixed $value): string
    {
        $fixed = number_format(abs((float) $value), 2, '.', '');
        [$whole, $paisa] = explode('.', $fixed);
        $last3 = substr($whole, -3);
        $rest = substr($whole, 0, -3);
        $grouped = $rest === '' ? $last3 : preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3;

        return '৳'.self::digits($grouped.'.'.$paisa);
    }

    /**
     * A quantity with up to 3 decimals and South Asian grouping, without
     * trailing zeros: 1000 becomes "১,০০০", 20.500 becomes "২০.৫".
     */
    public static function quantity(mixed $value): string
    {
        $fixed = rtrim(rtrim(number_format(abs((float) $value), 3, '.', ''), '0'), '.');
        [$whole, $part] = array_pad(explode('.', $fixed), 2, null);
        $last3 = substr($whole, -3);
        $rest = substr($whole, 0, -3);
        $grouped = $rest === '' ? $last3 : preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3;

        return self::digits(((float) $value < 0 ? '-' : '').$grouped.($part !== null ? '.'.$part : ''));
    }

    /** A date as DD-MM-YYYY, in Bangla digits when the page is in Bangla. */
    public static function date(?DateTimeInterface $value): string
    {
        return $value ? self::digits($value->format('d-m-Y')) : '';
    }

    /**
     * A code that somebody typed (a flat, a room, a table, a size, a number
     * plate): "A2" stays "A2" beside an English letter; one without such a
     * letter ("২০৩", "ক-১১", "টেবিল ৪") has the digits of the page (batch 51).
     *
     * @param  (\Closure(string): string)|null  $digits  digits of a paper, when they are not those of the page
     */
    public static function code(mixed $value, ?\Closure $digits = null): string
    {
        $value = (string) $value;

        return preg_match('/[A-Za-z]/', $value) === 1 ? (string) BanglaInput::digits($value) : ($digits ?? self::digits(...))($value);
    }

    /** Several codes in one line ("M, 38" or "MDF, ৫ ফুট"): each for itself, so a letter in one does not change the digits of the others. */
    public static function codes(mixed $value, string $between = ', '): string
    {
        return implode($between, array_map(self::code(...), explode($between, (string) $value)));
    }

    /**
     * The Dhaka day of a moment (created_at and the like, kept in UTC) as
     * DD-MM-YYYY: what was written at 2 at night belongs to that day, not to
     * the one before (batch 51). For a plain day use date().
     */
    public static function day(?DateTimeInterface $moment): string
    {
        return $moment ? self::date(CarbonImmutable::instance($moment)->setTimezone('Asia/Dhaka')) : '';
    }

    /** English digits to Bangla digits when the page language is Bangla. */
    public static function digits(string $value): string
    {
        return app()->getLocale() === 'bn' ? strtr($value, self::BN) : $value;
    }
}
