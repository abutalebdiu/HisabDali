<?php

namespace App\Modules\UnitConversions\Support;

use App\Models\Unit;
use App\Models\UnitConversion;
use App\Support\Display;
use Illuminate\Validation\Validator;

/**
 * Checks shared by the admin form and the business form (SRS M04.03):
 * the value sits inside the unit's allowed range (MSG-M04.03-02), and a new
 * value starts on or after the newest one already set for the same key
 * (FR-M04.03-04), never on the same day twice.
 */
class ConversionRules
{
    /** Up to 6 decimals, above 0 (numeric(18,6) CHECK factor > 0). */
    public static function factor(): array
    {
        return ['numeric', 'decimal:0,6', 'gt:0', 'max:999999999999.999999'];
    }

    /**
     * @param  array{scope: string, district?: ?string, upazila?: ?string, business_id?: ?string, item_id?: ?string}  $key
     */
    public static function check(Validator $validator, ?Unit $unit, mixed $factor, ?string $validFrom, array $key): void
    {
        if (! $unit || $validator->errors()->has('factor') || $validator->errors()->has('from_unit_id')) {
            return;
        }

        [$min, $max] = UnitConversion::range($unit->key);
        $base = UnitConversion::baseOf($unit);
        $en = app()->getLocale() === 'en';

        if (is_numeric($factor) && ((float) $factor < $min || (float) $factor > $max)) {
            $validator->errors()->add('factor', __('unit_conversions.out_of_range', [
                'unit' => $en ? $unit->name_en : $unit->name_bn,
                'min' => Display::number(UnitConversion::trim($min)),
                'max' => Display::number(UnitConversion::trim($max)),
                'base' => $en ? $base?->name_en : $base?->name_bn,
            ]));
        }

        if (! $validFrom || $validator->errors()->has('valid_from')) {
            return;
        }

        $latest = (new UnitConversion([
            'from_unit_id' => $unit->id,
            'scope' => $key['scope'],
            'district' => $key['district'] ?? null,
            'upazila' => $key['upazila'] ?? null,
            'business_id' => $key['business_id'] ?? null,
            'item_id' => $key['item_id'] ?? null,
        ]))->history()->first();

        if ($latest && $validFrom <= $latest->valid_from->toDateString()) {
            $validator->errors()->add('valid_from', __('unit_conversions.valid_from_after', [
                'date' => Display::date($latest->valid_from),
            ]));
        }
    }
}
