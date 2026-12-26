<?php

namespace App\Modules\UnitConversions\Database\Seeders;

use App\Models\Unit;
use App\Models\UnitConversion;
use Illuminate\Database\Seeder;

/**
 * Whole-country unit values from SRS R1 Part 1, "Units and conversions"
 * (M04.03). বিঘা and কাঠা have none on purpose: they differ by area (OI-05)
 * and are set per district or upazila, or by each business.
 * Running it again changes nothing that is already there.
 */
class UnitConversionSeeder extends Seeder
{
    public const VALUES = [
        'gram' => '0.001',
        'maund' => '40',
        'quintal' => '100',
        'ton' => '1000',
        'acre' => '100',
        'hectare' => '247.105381',
        'sqft' => '0.002296',
        'hali' => '4',
        'dozen' => '12',
        // Batch 29 (M46.04).
        'sheet' => '1',
        'ream' => '500',
        'thousand' => '1000', // batch 38 (M64.01)
        'ml' => '0.001',
        'half_day' => '0.5',
    ];

    public function run(): void
    {
        foreach (self::VALUES as $key => $factor) {
            $unit = Unit::where('key', $key)->first();
            $base = $unit ? UnitConversion::baseOf($unit) : null;

            if (! $unit || ! $base) {
                continue;
            }

            UnitConversion::firstOrCreate(
                ['from_unit_id' => $unit->id, 'scope' => 'platform', 'valid_from' => '2000-01-01'],
                ['to_unit_id' => $base->id, 'factor' => $factor],
            );
        }
    }
}
