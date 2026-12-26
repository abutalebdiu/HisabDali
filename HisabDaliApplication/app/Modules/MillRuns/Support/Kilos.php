<?php

namespace App\Modules\MillRuns\Support;

use App\Models\Business;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Support\Display;

/**
 * M61.01 Kilos and maunds. Everything is counted in thousandths of a kilo; a
 * maund is what the business has set for it (M04.03), else 40 kilos. Added by
 * hand (batch 37).
 */
final class Kilos
{
    private const MAUND = 40000;

    /** A maund of this business in thousandths of a kilo; of one item when it has a value of its own. */
    public static function maund(Business $b, ?Item $item = null, ?string $date = null): int
    {
        if ($item !== null) {
            foreach (ItemUnits::options($item, $b, $date) as $o) {
                if ($o['key'] === 'maund') {
                    return max(1, intdiv($o['factor'], 1000));
                }
            }

            return self::MAUND;
        }

        $unit = Unit::query()->where('key', 'maund')->first();
        $row = $unit === null ? null : UnitConversion::resolve($unit, $b, null, $date);

        return $row === null || (float) $row->factor <= 0 ? self::MAUND : intdiv(Num::parse((string) $row->factor, Num::FACTOR), 1000);
    }

    /** "৩০ মণ ৩৪.৫ কেজি"; less than a maund is only kilos. */
    public static function text(int $milli, int $maund): string
    {
        $abs = abs($milli);
        $whole = intdiv($abs, $maund);
        $rest = $abs - $whole * $maund;
        $parts = array_filter([$whole > 0 ? __('mill_runs.units.maund', ['n' => Display::quantity($whole)]) : null, $rest > 0 || $whole === 0 ? self::kg($rest) : null]);

        return ($milli < 0 ? '−' : '').implode(' ', $parts);
    }

    /** "১,২৩৪.৫ কেজি" */
    public static function kg(int $milli): string
    {
        return ($milli < 0 ? '−' : '').__('mill_runs.units.kg', ['n' => Display::quantity(Num::format(abs($milli), Num::QTY))]);
    }

    /** "1234.5" for a cell of Excel and for a form. */
    public static function plain(int $milli): string
    {
        $s = Num::format($milli, Num::QTY);

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    /** Part of a whole in percent with one decimal; null when there is no whole. */
    public static function pct(int $part, int $whole): ?float
    {
        return $whole <= 0 ? null : round($part * 100 / $whole, 1);
    }

    public static function pctText(?float $pct): string
    {
        return $pct === null ? '' : Display::quantity($pct).'%';
    }

    /** Paisa of so many kilos at a price of a maund, or of a kilo when $per is a kilo. */
    public static function price(int $paisa, int $milli, int $per = 1000): int
    {
        return $milli <= 0 ? 0 : Num::mulDiv($paisa, $per, $milli);
    }
}
