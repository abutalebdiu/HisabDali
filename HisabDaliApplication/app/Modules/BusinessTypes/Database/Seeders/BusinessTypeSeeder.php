<?php

namespace App\Modules\BusinessTypes\Database\Seeders;

use App\Modules\BusinessTypes\Support\TypeSync;
use Illuminate\Database\Seeder;

/**
 * M31.02 The 46 business types, copied from the code data: names and icon
 * from SiteContent::businessTypes(), group and menus from BusinessGuide::find(),
 * preset from BusinessGuide::moduleCodes(), first release from the business
 * type table in Plan/01_Modules_SubModules.md.
 *
 * A type starts "open" when its own modules are built, which is every type
 * today (the SRS R1 plan opens only farm; the admin sets the rest to "coming").
 * Running it again adds missing types and brings those that no admin ever
 * changed up to the code (Support\TypeSync, batch 49); a type with a line in
 * its history is the admin's and is never overwritten.
 */
class BusinessTypeSeeder extends Seeder
{
    /** First release per type (Plan/01 business type table); the rest are R4. */
    public const RELEASES = [
        'farm' => 'r1', 'poultry' => 'r1', 'dairy' => 'r1',
        'retail' => 'r2', 'supplier' => 'r2',
        'transport' => 'r3', 'repair' => 'r3',
    ];

    public function run(): void
    {
        TypeSync::run();
    }
}
