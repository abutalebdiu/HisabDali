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
