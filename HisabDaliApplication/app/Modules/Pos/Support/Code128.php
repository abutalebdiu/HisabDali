<?php

namespace App\Modules\Pos\Support;

use InvalidArgumentException;

/**
 * M14.02 Code 128 barcodes drawn as SVG in plain PHP (no package). Written
 * by hand (batch 9).
 *
 * Code set B carries every printable ASCII character (item codes are
 * letters, digits, "-", "_", "." and "/", stored with English digits). A
 * code of digits only uses code set C (two digits per symbol, a shorter
 * bar): an even number of digits all in C; an odd number in C and the last
 * digit after a switch to B. Each symbol is 6 bar/space widths that add to
 * 11 modules; the check symbol is (start + Σ position × value) mod 103;
 * the stop symbol has 7 widths (13 modules). A quiet zone of 10 modules
 * sits on each side.
 */
final class Code128
{
    /** Bar and space widths of symbols 0–106 (106 = stop). */
    private const PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    public const START_B = 104;

    public const START_C = 105;

    public const CODE_B = 100;

    public const STOP = 106;

    public const QUIET = 10;

    /** Can this text be drawn (printable ASCII, 1 to 80 characters)? */
    public static function supports(string $text): bool
    {
        return $text !== '' && strlen($text) <= 80 && preg_match('/^[\x20-\x7E]+$/', $text) === 1;
    }

    /**
     * The symbol values: start, data, check, stop.
     *
     * @return list<int>
     */
    public static function symbols(string $text): array
    {
        if (! self::supports($text)) {
            throw new InvalidArgumentException('Code 128 takes 1 to 80 printable ASCII characters.');
        }

        $values = [];

        if (preg_match('/^\d+$/', $text) === 1 && strlen($text) >= 4) {
            $values[] = self::START_C;
            $even = strlen($text) - (strlen($text) % 2);
            for ($i = 0; $i < $even; $i += 2) {
                $values[] = (int) substr($text, $i, 2);
            }
            if ($even < strlen($text)) {
                $values[] = self::CODE_B;
                $values[] = ord($text[$even]) - 32;
            }
        } else {
            $values[] = self::START_B;
            foreach (str_split($text) as $char) {
                $values[] = ord($char) - 32;
            }
        }

        $check = $values[0];
        foreach (array_slice($values, 1) as $i => $value) {
            $check += ($i + 1) * $value;
        }

        $values[] = $check % 103;
        $values[] = self::STOP;

        return $values;
    }

    /**
     * Widths of bars and spaces in modules, bar first, quiet zones not included.
     *
     * @return list<int>
     */
    public static function widths(string $text): array
    {
        $out = [];
        foreach (self::symbols($text) as $value) {
            foreach (str_split(self::PATTERNS[$value]) as $w) {
                $out[] = (int) $w;
            }
        }

        return $out;
    }

    /** Total width in modules, quiet zones included. */
    public static function modules(string $text): int
    {
        return array_sum(self::widths($text)) + 2 * self::QUIET;
    }

    /**
     * An inline SVG of the barcode, black bars on white; the width is
     * modules × $module pixels (scales with the page, crisp edges).
     */
    public static function svg(string $text, float $module = 1.4, int $height = 40): string
    {
        $widths = self::widths($text);
        $total = array_sum($widths) + 2 * self::QUIET;
        $x = self::QUIET;
        $rects = '';

        foreach ($widths as $i => $w) {
            if ($i % 2 === 0) {
                $rects .= '<rect x="'.$x.'" y="0" width="'.$w.'" height="'.$height.'"/>';
            }
            $x += $w;
        }

        $label = htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $px = rtrim(rtrim(number_format($total * $module, 2, '.', ''), '0'), '.');

        return '<svg xmlns="http://www.w3.org/2000/svg" role="img" aria-label="'.$label.'" width="'.$px.'" height="'.$height.'" viewBox="0 0 '.$total.' '.$height.'" preserveAspectRatio="none" shape-rendering="crispEdges">'
            .'<rect width="'.$total.'" height="'.$height.'" fill="#fff"/><g fill="#000">'.$rects.'</g></svg>';
    }
}
