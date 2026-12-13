<?php

namespace App\Modules\Harvests\Support;

use App\Models\Business;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Modules\Stock\Support\StockSettings;
use App\Support\Display;

/**
 * Units a harvest can be entered in. Crop items keep stock in kg (base of
 * mass), so the form offers kg and every mass unit with a value in force for
 * the business (মণ = 40 কেজি or the business's own, কুইন্টাল, টন ...),
 * before the item exists; মণ (crop_display_unit) is chosen first
 * (BR-M09.01-04). The service checks the unit again for the item itself.
 */
final class HarvestUnits
{
    /** @return array<string, string> unit id => "মণ (৪০ কেজি)" */
    public static function options(Business $business, ?string $date = null): array
    {
        $en = app()->getLocale() === 'en';
        $out = [];

        foreach (Unit::query()->where('dimension', 'mass')->orderByDesc('is_base')->orderBy('sort')->get() as $unit) {
            if ($unit->is_base) {
                $out[(string) $unit->id] = $en ? $unit->name_en : $unit->name_bn;

                continue;
            }

            $row = UnitConversion::resolve($unit, $business, null, $date);

            if ($row && (float) $row->factor > 0) {
                $out[(string) $unit->id] = ($en ? $unit->name_en : $unit->name_bn).' ('.Display::quantity($row->factor).' '.($en ? 'kg' : 'কেজি').')';
            }
        }

        return $out;
    }

    public static function defaultUnit(Business $business): ?string
    {
        $id = Unit::where('key', StockSettings::cropDisplayUnit($business))->value('id');

        return $id ? (string) $id : Unit::where('key', 'kg')->value('id');
    }
}
