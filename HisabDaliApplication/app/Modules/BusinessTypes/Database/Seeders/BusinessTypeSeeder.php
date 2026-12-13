<?php

namespace App\Modules\BusinessTypes\Database\Seeders;

use App\Modules\BusinessTypes\Models\BusinessType;
use App\Support\Site\BusinessGuide;
use App\Support\Site\SiteContent;
use Illuminate\Database\Seeder;

/**
 * M31.02 The 46 business types, copied from the code data: names and icon
 * from SiteContent::businessTypes(), group and menus from BusinessGuide::find(),
 * preset from BusinessGuide::moduleCodes(), first release from the business
 * type table in Plan/01_Modules_SubModules.md.
 *
 * Every type starts "open", because today every type can be chosen at sign-up
 * (the SRS R1 plan opens only farm; the admin sets the rest to "coming" here).
 * Running it again adds missing types only; it never overwrites a type the
 * admin has edited.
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
        foreach (SiteContent::businessTypes() as $i => $type) {
            $code = $type['code'];

            if (BusinessType::where('key', $code)->exists()) {
                continue;
            }

            $guide = BusinessGuide::find($code);

            if ($guide === null) {
                continue;
            }

            $row = new BusinessType;
            $row->forceFill([
                'key' => $code,
                'name_bn' => $type['bn'],
                'name_en' => $type['en'],
                'group' => $guide['group'],
                'icon' => $type['icon'],
                'release' => self::RELEASES[$code] ?? 'r4',
                'sort' => ($i + 1) * 10,
                'status' => BusinessType::OPEN,
                'preset' => BusinessGuide::moduleCodes($code),
                'menus' => $guide['menus'],
            ])->save();
        }
    }
}
