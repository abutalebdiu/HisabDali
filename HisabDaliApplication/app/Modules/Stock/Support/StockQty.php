<?php

namespace App\Modules\Stock\Support;

use App\Models\Business;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Modules\Items\Models\Item;
use App\Support\Display;

/**
 * A quantity the way the farmer says it (BR-M09.01-04): produce in the
 * business's crop display unit, so 800.000 kg is "২০ মণ" and 1,234.500 kg
 * is "৩০ মণ ৩৪.৫ কেজি"; other items in their base unit, with the pack count
 * when they have one ("১,০০০ কেজি (২০ বস্তা)"). A negative quantity reads
 * "−৭ মণ" (BR-M09.02-06; the page adds the word "ঘাটতি").
 */
final class StockQty
{
    /** @var array<string, ?int> business id => factor of the display unit (millionths) */
    private static array $factors = [];

    public static function text(Item $item, mixed $qtyBase, ?Business $business = null): string
    {
        $milli = Num::parse($qtyBase === null ? '0' : (string) $qtyBase, Num::QTY);
        $sign = $milli < 0 ? '−' : '';
        $abs = abs($milli);
        $unit = $item->unitSymbol();

        if ($business && StockAccounts::kindOf($item) === 'produce' && $item->baseUnit?->dimension === 'mass') {
            [$factor, $symbol] = self::display($business, $item);

            if ($factor && $factor > 0 && $item->baseUnit->key === 'kg') {
                // factor is kg per display unit, in millionths; whole display units, then the rest in kg.
                $perUnitMilli = intdiv($factor, 1000);
                if ($perUnitMilli > 0) {
                    $whole = intdiv($abs, $perUnitMilli);
                    $rest = $abs - $whole * $perUnitMilli;
                    $parts = [];
                    if ($whole > 0) {
                        $parts[] = Display::quantity($whole).' '.$symbol;
                    }
                    if ($rest > 0 || $whole === 0) {
                        $parts[] = Display::quantity(Num::format($rest, 3)).' '.$unit;
                    }

                    return $sign.implode(' ', $parts);
                }
            }
        }

        $text = $sign.Display::quantity(Num::format($abs, 3)).' '.$unit;

        if ($item->pack_factor && (float) $item->pack_factor > 0 && $abs > 0) {
            $packs = Num::mulDiv($abs, 1000000, Num::parse((string) $item->pack_factor, Num::FACTOR));
            $text .= ' ('.$sign.Display::quantity(Num::format($packs, 3)).' '.$item->packSymbol().')';
        }

        return $text;
    }

    /** @return array{0: ?int, 1: string} factor and symbol of the display unit */
    private static function display(Business $business, Item $item): array
    {
        $key = StockSettings::cropDisplayUnit($business);
        $unit = Unit::where('key', $key)->first();

        if (! $unit) {
            return [null, ''];
        }

        $cacheKey = $business->getKey().'|'.$key;
        if (! array_key_exists($cacheKey, self::$factors)) {
            $row = UnitConversion::resolve($unit, $business);
            self::$factors[$cacheKey] = $row ? Num::parse((string) $row->factor, Num::FACTOR) : null;
        }

        return [self::$factors[$cacheKey], app()->getLocale() === 'en' ? $unit->symbol_en : $unit->symbol_bn];
    }
}
