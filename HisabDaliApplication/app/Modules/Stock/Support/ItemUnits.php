<?php

namespace App\Modules\Stock\Support;

use App\Models\Business;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Modules\Items\Models\Item;
use App\Support\Display;

/**
 * The units a quantity of an item can be entered in, each with its factor
 * to the item's base unit (BR-UNIT-01, BR-NUM-02): the base unit itself,
 * the item's own larger unit (pack, such as 1 বস্তা = 50 কেজি, BN-11), and
 * every other unit of the same dimension that has a value in force for this
 * business (মণ, গ্রাম, টন ...; UnitConversion::resolve). A unit with no
 * known value is not offered (MSG-M04.03-03).
 */
final class ItemUnits
{
    /**
     * @return array<string, array{label: string, factor: int, key: string}> unit id => label, factor in millionths, key
     */
    public static function options(Item $item, Business $business, ?string $date = null): array
    {
        $en = app()->getLocale() === 'en';
        $base = $item->baseUnit;
        $options = [];

        if ($base) {
            $options[(string) $base->id] = ['label' => $en ? $base->name_en : $base->name_bn, 'factor' => 1000000, 'key' => $base->key];
        }

        if ($item->pack_unit_id && $item->pack_factor && $item->packUnit) {
            $pack = $item->packUnit;
            $factor = Num::parse((string) $item->pack_factor, Num::FACTOR);
            $options[(string) $pack->id] = [
                'label' => ($en ? $pack->name_en : $pack->name_bn).' ('.Display::quantity($item->pack_factor).' '.$item->unitSymbol().')',
                'factor' => $factor,
                'key' => $pack->key,
            ];
        }

        if ($base) {
            $others = Unit::query()->where('dimension', $base->dimension)->where('is_base', false)->orderBy('sort')->get();

            foreach ($others as $unit) {
                if (isset($options[(string) $unit->id])) {
                    continue;
                }

                $row = UnitConversion::resolve($unit, $business, $item, $date);

                if (! $row || (float) $row->factor <= 0) {
                    continue;
                }

                $options[(string) $unit->id] = [
                    'label' => ($en ? $unit->name_en : $unit->name_bn).' ('.Display::quantity($row->factor).' '.$item->unitSymbol().')',
                    'factor' => Num::parse((string) $row->factor, Num::FACTOR),
                    'key' => $unit->key,
                ];
            }
        }

        return $options;
    }

    /** id => label, for a select. */
    public static function labels(Item $item, Business $business, ?string $date = null): array
    {
        return array_map(fn (array $o) => $o['label'], self::options($item, $business, $date));
    }

    /** Factor (millionths) of one unit for this item, or null when the unit cannot be used for it. */
    public static function factor(Item $item, Business $business, ?string $unitId, ?string $date = null): ?int
    {
        if ($unitId === null || $unitId === '') {
            return null;
        }

        // Its own two units need no look-up (batch 12: online products ask this for every row of a list).
        if ($unitId === (string) $item->base_unit_id) {
            return 1000000;
        }

        if ($unitId === (string) $item->pack_unit_id && $item->pack_factor) {
            return Num::parse((string) $item->pack_factor, Num::FACTOR);
        }

        return self::options($item, $business, $date)[$unitId]['factor'] ?? null;
    }

    /** The unit the form starts with: মণ for produce (crop_display_unit), else the base unit (BR-M09.01-04). */
    public static function defaultUnit(Item $item, Business $business): ?string
    {
        $options = self::options($item, $business);

        if (StockAccounts::kindOf($item) === 'produce') {
            $key = StockSettings::cropDisplayUnit($business);

            foreach ($options as $id => $o) {
                if ($o['key'] === $key) {
                    return $id;
                }
            }
        }

        return $item->base_unit_id ? (string) $item->base_unit_id : array_key_first($options);
    }
}
