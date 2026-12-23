<?php

namespace App\Modules\Zakat\Support;

use App\Modules\Stock\Support\Num;

/**
 * M13.19 Gold and silver as people weigh them: 1 bhori = 16 ana = 96 rati =
 * 11.664 g. Kept in half milligrams, so that every step is a whole number;
 * what is typed may have three decimals. Added by hand (batch 26).
 */
final class Weights
{
    /** Half milligrams in one of each. */
    public const UNITS = ['bhori' => 23328, 'ana' => 1458, 'rati' => 243, 'gram' => 2000];

    /** Thousandths of half milligrams in a bhori. */
    private const BHORI = 23328 * 1000;

    /** @param array<string, mixed> $row bhori, ana, rati, gram as typed @return int thousandths of a half milligram */
    public static function of(array $row): int
    {
        $sum = 0;

        foreach (self::UNITS as $unit => $size) {
            $sum += Num::parse((string) (blank($row[$unit] ?? null) ? '0' : $row[$unit]), 3) * $size;
        }

        return $sum;
    }

    /** What a weight is worth. The price is for a bhori of $priceCarat; without a carat of its own the piece counts as the same gold. */
    public static function worth(array $row, int $perBhori, ?int $priceCarat = null): int
    {
        $weight = self::of($row);
        $carat = (int) ($row['carat'] ?? 0);

        if ($priceCarat && $carat > 0 && $carat !== $priceCarat) {
            $weight = Num::mulDiv($weight, $carat, $priceCarat);
        }

        return Num::mulDiv($weight, $perBhori, self::BHORI);
    }

    /** Hundredths of a bhori at a price, half up. */
    public static function atPrice(int $hundredths, int $perBhori): int
    {
        return Num::mulDiv($perBhori, $hundredths, 100);
    }

    public static function isEmpty(array $row): bool
    {
        return self::of($row) === 0;
    }
}
