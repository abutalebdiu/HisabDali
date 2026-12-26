<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M60.05, M61.05 (batch 37): the catalog of papers knows the licence of the
 * feed trade, that of an agricultural market business, a food grain licence,
 * a certificate of a boiler and an environment clearance. A type an admin
 * made under the same key stays as it is. Months only where a source says
 * them: feed 12 (পশুখাদ্য বিধিমালা ২০১৩), medicine 24 (ঔষধ ও কসমেটিকস আইন
 * ২০২৩, section 15), the last only when no admin has touched that type.
 */
return new class extends Migration
{
    /** key => [name bn, name en, months, sort] */
    private const TYPES = [
        'feed_license' => ['পশুখাদ্য (ফিড) বিক্রির লাইসেন্স', 'Animal feed licence', 12, ['feed'], 251],
        'agri_market_license' => ['কৃষি বিপণন লাইসেন্স', 'Agricultural marketing licence', null, ['ricemill'], 252],
        'food_grain_license' => ['ফুডগ্রেইন লাইসেন্স', 'Food grain licence', null, ['ricemill'], 253],
        'boiler_certificate' => ['বয়লারের সনদ', 'Boiler certificate', null, ['ricemill'], 254],
        'environment_clearance' => ['পরিবেশ ছাড়পত্র', 'Environmental clearance', null, null, 255],
    ];

    public function up(): void
    {
        foreach (self::TYPES as $key => [$bn, $en, $months, $types, $sort]) {
            if (DB::table('document_types')->where('key', $key)->exists()) {
                continue;
            }

            DB::table('document_types')->insert([
                'id' => (string) Str::uuid7(), 'key' => $key, 'name_bn' => $bn, 'name_en' => $en, 'group_key' => 'licence', 'owner_kinds' => json_encode(['business']), 'business_types' => $types === null ? null : json_encode($types),
                'has_expiry' => true, 'validity_months' => $months, 'remind_days' => '60, 30, 7, 1', 'asks_number' => true, 'sort' => $sort, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // An admin who saved the type once has another updated_at.
        DB::table('document_types')->where('key', 'drug_license')->whereNull('validity_months')->whereColumn('updated_at', 'created_at')->update(['validity_months' => 24]);
    }

    public function down(): void
    {
        // A type papers already have stays: without it they would lose their name.
        DB::table('document_types')->whereIn('key', array_keys(self::TYPES))->whereNotIn('key', DB::table('documents')->select('kind'))->delete();
        DB::table('document_types')->where('key', 'drug_license')->where('validity_months', 24)->whereColumn('updated_at', 'created_at')->update(['validity_months' => null]);
    }
};
