<?php

namespace App\Support;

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

    /** English digits to Bangla digits when the page language is Bangla. */
    public static function digits(string $value): string
    {
        return app()->getLocale() === 'bn' ? strtr($value, self::BN) : $value;
    }
}
