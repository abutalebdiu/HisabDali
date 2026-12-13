<?php

namespace App\Modules\SmsPacks\Database\Seeders;

use App\Modules\SmsPacks\Models\SmsPack;
use Illuminate\Database\Seeder;

/**
 * M24.12 The starting SMS packs (Plan/01 M32 decision of 13 December 2026,
 * decision গ৫): ১০০টা ৳৫০, ৫০০টা ৳২০০, ১,০০০টা ৳৩৮০, ৫,০০০টা ৳১,৮০০.
 * Every price per SMS (৳০.৩৬ to ৳০.৫০) is above the proposed non-masking
 * cost ৳০.৩৫. Safe for every environment. Running it again adds nothing
 * (matched by SMS count) and never changes a price the admin set.
 */
class SmsPackSeeder extends Seeder
{
    /** sms_count, name bn, name en, price in paisa, sort */
    public const PACKS = [
        [100, '১০০ SMS', '100 SMS', 5000, 10],
        [500, '৫০০ SMS', '500 SMS', 20000, 20],
        [1000, '১,০০০ SMS', '1,000 SMS', 38000, 30],
        [5000, '৫,০০০ SMS', '5,000 SMS', 180000, 40],
    ];

    public function run(): void
    {
        foreach (self::PACKS as [$count, $bn, $en, $paisa, $sort]) {
            if (SmsPack::query()->where('sms_count', $count)->exists()) {
                continue;
            }

            SmsPack::query()->create([
                'name_bn' => $bn,
                'name_en' => $en,
                'sms_count' => $count,
                'price_paisa' => $paisa,
                'valid_days' => 0,
                'sort' => $sort,
            ]);
        }
    }
}
