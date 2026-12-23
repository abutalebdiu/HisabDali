<?php

namespace App\Modules\PressRates\Support;

use App\Modules\Stock\Support\Num;

/**
 * M46.02 The sums of a printing press, pure and in whole numbers: lengths in
 * thousandths of an inch ("mil"), money in paisa, percents in 1/100 of a
 * percent. Nothing is read or written here. Worked by hand in
 * Tests\PressMathTest.
 *
 * Words: a whole sheet is what the paper is bought as (23 x 36). It is cut
 * into printing sheets that go into the machine. On a printing sheet stand so
 * many pieces side by side. One impression is one printing sheet going
 * through the machine once.
 *
 * Added by hand (batch 28).
 */
final class PressMath
{
    /** A length as typed ("8.5", inch, cm or mm) in thousandths of an inch. */
    public static function mil(string|int|float|null $value, string $unit = 'in'): int
    {
        $milli = (int) round(((float) $value) * 1000);

        return match ($unit) {
            'cm' => intdiv($milli * 100 + 127, 254),
            'mm' => intdiv($milli * 10 + 127, 254),
            default => $milli,
        };
    }

    /** How many pieces of a side stand in a row; between two there is the gap, after the last one there is none. */
    public static function along(int $sheet, int $piece, int $gap): int
    {
        return $piece <= 0 || $piece > $sheet ? 0 : intdiv($sheet + $gap, $piece + $gap);
    }

    /**
     * Pieces on a sheet, the way that takes more of the two; all lie the same way.
     *
     * @return array{n: int, across: int, down: int, turned: bool}
     */
    public static function ups(int $sheetW, int $sheetH, int $w, int $h, int $gap = 0): array
    {
        [$a, $b] = [self::along($sheetW, $w, $gap), self::along($sheetH, $h, $gap)];
        [$c, $d] = [self::along($sheetW, $h, $gap), self::along($sheetH, $w, $gap)];

        return $c * $d > $a * $b ? ['n' => $c * $d, 'across' => $c, 'down' => $d, 'turned' => true] : ['n' => $a * $b, 'across' => $a, 'down' => $b, 'turned' => false];
    }

    /** Does a sheet go into the machine, one way or the other? */
    public static function goesIn(int $w, int $h, int $maxW, int $maxH, int $minW = 0, int $minH = 0): bool
    {
        [$s, $l] = [min($w, $h), max($w, $h)];

        return $s <= min($maxW, $maxH) && $l <= max($maxW, $maxH) && $s >= min($minW, $minH) && $l >= max($minW, $minH);
    }

    /**
     * The best way to cut a whole sheet for the machine: most pieces from the
     * whole sheet, and of those the fewest cuts (so the fewest impressions).
     *
     * @return array{cuts: int, by: array{0: int, 1: int}, w: int, h: int, ups: int, across: int, down: int, turned: bool}|null null when nothing fits
     */
    public static function layout(int $sheetW, int $sheetH, int $w, int $h, int $gap, int $maxW, int $maxH, int $minW = 0, int $minH = 0, int $most = 6): ?array
    {
        $best = null;

        for ($a = 1; $a <= $most; $a++) {
            for ($b = 1; $b <= $most; $b++) {
                [$pw, $ph] = [intdiv($sheetW, $a), intdiv($sheetH, $b)];

                if (! self::goesIn($pw, $ph, $maxW, $maxH, $minW, $minH)) {
                    continue;
                }

                $ups = self::ups($pw, $ph, $w, $h, $gap);
                $n = $ups['n'] * $a * $b;

                if ($ups['n'] > 0 && ($best === null || $n > $best['ups'] * $best['cuts'] || ($n === $best['ups'] * $best['cuts'] && $a * $b < $best['cuts']))) {
                    $best = ['cuts' => $a * $b, 'by' => [$a, $b], 'w' => $pw, 'h' => $ph, 'ups' => $ups['n'], 'across' => $ups['across'], 'down' => $ups['down'], 'turned' => $ups['turned']];
                }
            }
        }

        return $best;
    }

    /**
     * A whole sheet cut into just so many printing sheets, however large the machine is (somebody wrote the number by hand).
     *
     * @return array{cuts: int, by: array{0: int, 1: int}, w: int, h: int, ups: int, across: int, down: int, turned: bool}
     */
    public static function cut(int $sheetW, int $sheetH, int $cuts, int $w, int $h, int $gap): array
    {
        $best = null;

        for ($a = 1; $a <= $cuts; $a++) {
            if ($cuts % $a === 0) {
                [$pw, $ph] = [intdiv($sheetW, $a), intdiv($sheetH, intdiv($cuts, $a))];
                $ups = self::ups($pw, $ph, $w, $h, $gap);

                if ($best === null || $ups['n'] > $best['ups']) {
                    $best = ['cuts' => $cuts, 'by' => [$a, intdiv($cuts, $a)], 'w' => $pw, 'h' => $ph, 'ups' => $ups['n'], 'across' => $ups['across'], 'down' => $ups['down'], 'turned' => $ups['turned']];
                }
            }
        }

        return $best;
    }

    /** Whole things out of a division, the last one also when it is not full. */
    public static function up(int $a, int $b): int
    {
        return $b <= 0 ? 0 : intdiv($a + $b - 1, $b);
    }

    /** Leaves of a book: two pages each. */
    public static function leaves(int $pages): int
    {
        return self::up($pages, 2);
    }

    /** Different sets of plates: a book has many leaves, and a printing sheet holds only so many. */
    public static function forms(int $designs, int $ups): int
    {
        return max(1, self::up($designs, $ups));
    }

    /** Printing sheets: what is needed, and what is wasted (setting up for each set of plates, and so many of a hundred while running). @return array{net: int, waste: int, all: int} */
    public static function sheets(int $pieces, int $ups, int $forms, int $setup, int $wasteBp): array
    {
        $net = self::up($pieces, $ups);
        $waste = $forms * $setup + self::up($net * $wasteBp, 10000);

        return ['net' => $net, 'waste' => $waste, 'all' => $net + $waste];
    }

    /** How often a sheet goes through the machine for both sides. */
    public static function passes(int $front, int $back, int $coloursInOnePass): int
    {
        return self::up($front, max(1, $coloursInOnePass)) + self::up($back, max(1, $coloursInOnePass));
    }

    /** Money for $n things of which $per cost $paisa, to the nearest paisa. */
    public static function cost(int $n, int $paisa, int $per = 1): int
    {
        return $per <= 0 ? 0 : Num::mulDiv($n, $paisa, $per);
    }

    /** The price: cost and profit on it, up to the next whole step. */
    public static function price(int $cost, int $profitBp, int $step = 1): int
    {
        return self::up($cost * (10000 + $profitBp), 10000 * max(1, $step)) * max(1, $step);
    }
}
