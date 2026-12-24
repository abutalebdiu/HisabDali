<?php

namespace App\Modules\Flats\Support;

use App\Support\Display;

/** M50.01 Numbers for many flats at once: floors times flats on each floor, in the way people number them here. It only makes a proposal. Added by hand (batch 31). */
final class FlatNumbers
{
    /** letter: A1, A2, B1; dash: A-1; floor: 101, 102, 201; side: 1A, 1B, 2A */
    public const PATTERNS = ['letter', 'dash', 'floor', 'side'];

    /** @return list<array{number: string, floor: int}> @throws FlatException floors, many_max */
    public static function make(int $from, int $to, int $each, string $pattern): array
    {
        $to < $from && throw new FlatException('floors', [], 'floor_to');
        $most = (int) FlatSettings::get('many_max');
        ($to - $from + 1) * $each > $most && throw new FlatException('many_max', ['n' => Display::number($most)], 'per_floor');
        $out = [];

        for ($floor = $from; $floor <= $to; $floor++) {
            for ($i = 1; $i <= $each; $i++) {
                $out[] = ['floor' => $floor, 'number' => match ($pattern) {
                    // The first of these floors is A, also when it is the ground floor.
                    'letter' => self::letter($floor - $from).$i,
                    'dash' => self::letter($floor - $from).'-'.$i,
                    'side' => ($floor === 0 ? 'G' : (string) $floor).self::letter($i - 1),
                    default => ($floor === 0 ? 'G' : (string) $floor).sprintf('%02d', $i),
                }];
            }
        }

        return $out;
    }

    /** 0 = A, 25 = Z, 26 = AA. */
    private static function letter(int $n): string
    {
        return ($n >= 26 ? chr(64 + intdiv($n, 26)) : '').chr(65 + $n % 26);
    }
}
