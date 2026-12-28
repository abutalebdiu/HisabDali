<?php

namespace App\Modules\BookGoods\Support;

use App\Support\BanglaInput;

/**
 * M66.01 The number of a book. ISBN-13 is an EAN-13 number (978 or 979, the
 * last digit checks the rest with weights 1 and 3); an ISBN-10 has a check
 * digit modulo 11 (X = 10) and becomes an ISBN-13 with 978 in front and a new
 * check digit. Added by hand (batch 39).
 */
final class Isbn
{
    /** Bangla digits made English, spaces and dashes off; '' when nothing is left. */
    public static function clean(mixed $typed): string
    {
        return is_string($typed) ? mb_strtoupper((string) preg_replace('/[\s\x{00A0}\-\x{2010}-\x{2015}]+/u', '', (string) BanglaInput::digits($typed))) : '';
    }

    /** A whole ISBN whose last digit is right. */
    public static function good(string $isbn): bool
    {
        if (preg_match('/^97[89]\d{10}$/D', $isbn) === 1) {
            return self::check13(substr($isbn, 0, 12)) === $isbn[12];
        }

        if (preg_match('/^\d{9}[\dX]$/D', $isbn) !== 1) {
            return false;
        }

        $sum = 0;

        for ($i = 0; $i < 10; $i++) {
            $sum += (10 - $i) * ($isbn[$i] === 'X' ? 10 : (int) $isbn[$i]);
        }

        return $sum % 11 === 0;
    }

    /** The number as it is kept: 13 digits for a right ISBN, else as it is. */
    public static function keep(string $isbn): string
    {
        return strlen($isbn) === 10 && self::good($isbn) ? '978'.substr($isbn, 0, 9).self::check13('978'.substr($isbn, 0, 9)) : $isbn;
    }

    private static function check13(string $twelve): string
    {
        $sum = 0;

        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $twelve[$i] * ($i % 2 === 0 ? 1 : 3);
        }

        return (string) ((10 - $sum % 10) % 10);
    }
}
