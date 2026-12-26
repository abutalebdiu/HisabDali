<?php

namespace App\Modules\FatCattle\Support;

/**
 * M59.01, M59.03 The weight of a cow or bull out of two lengths of a tape:
 * length x girth x girth in inches, divided by 660, gives kilos. Always an
 * estimate; a scale is better.
 *
 * Sources: an animal husbandry extension officer of the Upazila Livestock
 * Office, Bholahat, in risingbd.com of 14 July 2021 (by 660, kilos); Oregon
 * State University Extension, weight calculator (by 300, pounds), which is the
 * same sum. Both speak of cattle, so other kinds are not worked out.
 * Added by hand (batch 36).
 */
final class Tape
{
    /** Kilos with one digit after the point, or null when a length is missing. */
    public static function kilos(string|float|null $girthIn, string|float|null $lengthIn): ?float
    {
        $girth = (float) $girthIn;
        $length = (float) $lengthIn;

        return $girth <= 0 || $length <= 0 ? null : round($length * $girth * $girth / (float) FatSettings::get('tape_by'), 1);
    }

    /** Inches of what was typed in inches or centimetres. */
    public static function inches(string|float|null $typed, string $unit): ?float
    {
        $v = (float) $typed;

        return $v <= 0 ? null : round($unit === 'cm' ? $v / (float) FatSettings::get('inch') : $v, 2);
    }

    /** Only cattle: the sources say nothing of goats, sheep or buffaloes. */
    public static function fits(string $kind): bool
    {
        return in_array($kind, (array) FatSettings::get('tape_kinds'), true);
    }

    /**
     * One weight as a form gives it: kilos typed win; else out of the tape.
     *
     * @param  array{kg?: mixed, how?: mixed, girth?: mixed, length?: mixed}  $in
     * @return array{kg: ?float, how: ?string, girth: ?float, length: ?float} lengths in inches
     */
    public static function read(array $in, string $unit): array
    {
        $girth = self::inches($in['girth'] ?? null, $unit);
        $length = self::inches($in['length'] ?? null, $unit);
        $typed = filled($in['kg'] ?? null) ? (float) $in['kg'] : null;
        $kg = $typed ?? self::kilos($girth, $length);

        return ['kg' => $kg, 'how' => $kg === null ? null : ($typed === null ? 'tape' : (in_array($in['how'] ?? null, ['scale', 'eye'], true) ? $in['how'] : 'scale')), 'girth' => $girth, 'length' => $length];
    }
}
