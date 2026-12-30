<?php

namespace App\Support;

/**
 * The one way this app writes a CSV line. A name or note somebody typed that
 * begins like a formula (=, +, -, @, tab) stays a text when a spreadsheet
 * opens the file: it gets an apostrophe in front. Numbers, also negative
 * ones and those with Bangla digits, commas or a percent sign, stay as they
 * are. Every fputcsv of the app goes through put(); tests/Feature/CsvGuardTest
 * finds one that does not. (In XLSX files typed text is written as a text
 * cell, which is never worked out.) Added by hand (batch 51).
 */
final class Csv
{
    private const NUMBER = '/^[+\-]?[\d০-৯][\d০-৯.,\s]*%?$/u';

    /** @param resource $handle @param array<int|string, mixed> $cells */
    public static function put($handle, array $cells, string $separator = ',', string $enclosure = '"', string $escape = '\\'): int|false
    {
        return fputcsv($handle, array_map(self::cell(...), $cells), $separator, $enclosure, $escape);
    }

    public static function cell(mixed $value): mixed
    {
        if (! is_string($value) && ! $value instanceof \Stringable) {
            return $value;
        }

        $text = (string) $value;

        return preg_match('/^[=+\-@\t\r\n]|^(?:＝|＋|－|＠)/', $text) === 1 && $text !== '-' && ! is_numeric($text) && preg_match(self::NUMBER, $text) !== 1 ? "'".$text : $text;
    }
}
