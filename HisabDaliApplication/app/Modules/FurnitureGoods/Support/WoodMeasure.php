<?php

namespace App\Modules\FurnitureGoods\Support;

use App\Modules\Stock\Support\Num;
use App\Support\BanglaInput;

/**
 * M71.02 Cubic feet of wood, the way it is measured in the country (source S1:
 * শিক্ষক বাতায়ন, teachers.gov.bd, blog 826496):
 *
 *   sawn wood   length (feet) × width (inches) × thickness (inches) ÷ 144
 *   round log   length (feet) × girth (inches) × girth (inches) ÷ 2304
 *
 * Everything is reckoned with whole thousandths of an inch, so nothing is
 * lost on the way; the result is thousandths of a cubic foot, half up. Added
 * by hand (batch 42).
 */
final class WoodMeasure
{
    /**
     * "৮ ফুট ৬ ইঞ্চি", "8' 6"", "8.5", "6 1/2" as thousandths of an inch. A
     * bare number is in feet or in inches, as $unit says. Null: not understood
     * or not above zero.
     */
    public static function milliInch(mixed $typed, string $unit): ?int
    {
        if (! is_string($typed) && ! is_numeric($typed)) {
            return null;
        }

        $text = mb_strtolower(trim((string) BanglaInput::digits((string) $typed)));
        $text = str_replace(['’', '‘', '′', '`', '“', '”', '″', "''", '½', '¼', '¾', ','], ["'", "'", "'", "'", '"', '"', '"', '"', ' 1/2', ' 1/4', ' 3/4', ''], $text);
        $text = preg_replace(['/\s*(ফুট|ফিট|feet|foot|ft\.?)\s*/u', '/\s*(ইঞ্চি|ইঞ্চ|inches|inch|in\.?)\s*/u'], ["' ", '" '], $text) ?? '';
        $n = '(\d{1,6}(?:\.\d{1,4})?(?:\s+\d{1,2}\/\d{1,2})?|\d{1,2}\/\d{1,2})';

        if (preg_match('/^'.$n.'$/D', trim($text), $m) === 1) {
            $milli = self::number($m[1], $unit === 'ft' ? 12 : 1);
        } elseif (preg_match('/^(?:'.$n."\s*')?\s*(?:".$n.'\s*"?)?$/D', trim($text), $m, PREG_UNMATCHED_AS_NULL) === 1 && (($m[1] ?? null) !== null || ($m[2] ?? null) !== null)) {
            $feet = ($m[1] ?? null) === null ? 0 : self::number($m[1], 12);
            $inch = ($m[2] ?? null) === null ? 0 : self::number($m[2], 1);
            $milli = $feet === null || $inch === null ? null : $feet + $inch;
        } else {
            $milli = null;
        }

        return $milli !== null && $milli > 0 ? $milli : null;
    }

    /** A round log, or so many of the same measure: thousandths of a cubic foot. All in thousandths of an inch. */
    public static function log(int $length, int $girth, int $pieces = 1): int
    {
        // feet × in × in ÷ 2304 = in³ ÷ 27648; three times thousandths, so 10⁹, and thousandths wanted.
        return self::divide([$length, $girth, $girth, $pieces], 27648 * 1000000);
    }

    /** Sawn wood: thousandths of a cubic foot. */
    public static function plank(int $length, int $width, int $thick, int $pieces = 1): int
    {
        return self::divide([$length, $width, $thick, $pieces], 1728 * 1000000);
    }

    /**
     * A typed row (length, girth or width and thick, pieces) with its cubic feet.
     *
     * @param  array<string, mixed>  $row
     * @return array{length: string, girth?: string, width?: string, thick?: string, pieces: int, cft: int}
     *
     * @throws FurnitureException measure (field: the box that is not understood)
     */
    public static function row(array $row, bool $log, string $field): array
    {
        $most = ['length' => (int) FurnitureSettings::get('length_max') * 12000] + array_fill_keys(['girth', 'width', 'thick'], (int) FurnitureSettings::get('inch_max') * 1000);
        $size = $out = [];

        foreach ($log ? ['length', 'girth'] : ['length', 'width', 'thick'] as $key) {
            $size[$key] = self::milliInch($row[$key] ?? null, $key === 'length' ? 'ft' : 'in');
            $size[$key] !== null && $size[$key] <= $most[$key] || throw new FurnitureException('measure', ['what' => __('furniture_goods.measure.'.$key)], $field.'.'.$key);
            $out[$key] = mb_substr(trim((string) $row[$key]), 0, 30);
        }

        $typed = blank($row['pieces'] ?? null) ? '1' : (is_scalar($row['pieces']) ? trim((string) BanglaInput::digits((string) $row['pieces'])) : '');
        $pieces = preg_match('/^\d{1,6}$/D', $typed) === 1 ? (int) $typed : 0;
        $pieces > 0 && $pieces <= (int) FurnitureSettings::get('pieces_max') || throw new FurnitureException('pieces', [], $field.'.pieces');
        $cft = $log ? self::log($size['length'], $size['girth'], $pieces) : self::plank($size['length'], $size['width'], $size['thick'], $pieces);
        $cft > 0 || throw new FurnitureException('too_small', [], $field.'.length');

        return $out + ['pieces' => $pieces, 'cft' => $cft];
    }

    /** Is there anything in this row of measures? @param mixed $row */
    public static function filled(mixed $row): bool
    {
        return is_array($row) && array_filter(array_intersect_key($row, array_flip(['length', 'girth', 'width', 'thick'])), fn ($v) => filled($v)) !== [];
    }

    // ------------------------------------------------------------------ steps

    /** "6 1/2" × 1000 × $times, whole; null for a division by zero. */
    private static function number(string $text, int $times): ?int
    {
        if (preg_match('/^(?:(\d+(?:\.\d+)?)\s+)?(\d+)\/(\d+)$/D', $text, $m) === 1) {
            return (int) $m[3] === 0 ? null : ($m[1] === '' ? 0 : Num::mulDiv(Num::parse($m[1], 4), $times, 10)) + Num::mulDiv((int) $m[2] * 1000, $times, (int) $m[3]);
        }

        return Num::mulDiv(Num::parse($text, 4), $times, 10);
    }

    /**
     * Product ÷ divisor, half up, exact: the factors are first shortened
     * against the divisor and then multiplied in parts of nine digits, because
     * three lengths and a number of pieces do not fit into one whole number.
     *
     * @param  list<int>  $factors
     */
    private static function divide(array $factors, int $by): int
    {
        foreach ($factors as $i => $f) {
            $g = self::common($f, $by);
            $factors[$i] = intdiv($f, max(1, $g));
            $by = intdiv($by, max(1, $g));
        }

        // Long multiplication, base 10⁶ (each step stays far below the largest whole number).
        $parts = [1];

        foreach ($factors as $f) {
            $carry = 0;

            foreach ($parts as $i => $p) {
                $carry += $p * $f;
                $parts[$i] = $carry % 1000000;
                $carry = intdiv($carry, 1000000);
            }

            while ($carry > 0) {
                $parts[] = $carry % 1000000;
                $carry = intdiv($carry, 1000000);
            }
        }

        // Long division from the top; $by is below 2.8 × 10¹⁰, so rest × 10⁶ still fits.
        [$out, $rest] = [0, 0];

        foreach (array_reverse($parts) as $p) {
            $rest = $rest * 1000000 + $p;
            $out = $out * 1000000 + intdiv($rest, $by);
            $rest %= $by;
        }

        return $out + ($rest * 2 >= $by ? 1 : 0);
    }

    private static function common(int $a, int $b): int
    {
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }

        return $a;
    }
}
