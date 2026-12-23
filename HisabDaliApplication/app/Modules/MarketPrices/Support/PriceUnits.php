<?php

namespace App\Modules\MarketPrices\Support;

use App\Support\Display;

/**
 * M29.01 The units prices are told in, and the exact way between them.
 * A price is kept in "milli": thousandths of a paisa for one base unit (kg,
 * piece or litre). ৳1,255 a maund = 125,500 paisa / 40 kg = 3,137,500 milli,
 * so no unit below loses anything. Added by hand (batch 25).
 */
final class PriceUnits
{
    /** Unit => [base unit, how many base units it holds]. */
    public const UNITS = [
        'kg' => ['kg', 1],
        'maund' => ['kg', 40],
        'piece' => ['piece', 1],
        'hali' => ['piece', 4],
        'hundred' => ['piece', 100],
        'litre' => ['litre', 1],
    ];

    public static function base(string $unit): string
    {
        return self::UNITS[$unit][0];
    }

    /** Units a price told in $unit can also be shown and told in, e.g. kg => ['kg', 'maund']. @return list<string> */
    public static function family(string $unit): array
    {
        $base = self::base($unit);

        return array_keys(array_filter(self::UNITS, fn (array $u) => $u[0] === $base));
    }

    /** Paisa for one $unit => milli (exact). */
    public static function toMilli(int $paisa, string $unit): int
    {
        return intdiv($paisa * 1000, self::UNITS[$unit][1]);
    }

    /** Milli => paisa for one $unit, rounded to the whole paisa. */
    public static function toPaisa(int $milli, string $unit): int
    {
        return intdiv($milli * self::UNITS[$unit][1] + 500, 1000);
    }

    /** "৳১,২৫৫.০০": the price of one $unit; whole taka without the paisa. */
    public static function money(int $milli, string $unit): string
    {
        $paisa = self::toPaisa($milli, $unit);
        $shown = Display::money($paisa / 100);

        return $paisa % 100 === 0 ? mb_substr($shown, 0, -3) : $shown;
    }

    /** "কেজি", "মণ (৪০ কেজি)"; short: "মণ". */
    public static function label(string $unit, bool $short = false): string
    {
        return (string) __('market_prices.units.'.$unit.($short ? '_short' : ''));
    }

    /** "প্রতি মণ ৳১,২০০ থেকে ৳১,৩০০", or one sum when both are the same. */
    public static function range(int $low, int $high, string $unit): string
    {
        $a = self::money($low, $unit);
        $b = self::money($high, $unit);

        return (string) __('market_prices.range.'.($a === $b ? 'one' : 'two'), ['unit' => self::label($unit, true), 'low' => $a, 'high' => $b]);
    }
}
