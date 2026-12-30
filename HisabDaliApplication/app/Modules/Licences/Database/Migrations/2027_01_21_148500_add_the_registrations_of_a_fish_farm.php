<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M85.05 (batch 47): the catalog of papers knows the registration of a
 * hatchery and of a fish farm. 12 months for the first: মৎস্য হ্যাচারি আইন,
 * ২০১০, section 4(4). For the second no length was found, so none is
 * proposed. A type an admin made under the same key stays as it is.
 */
return new class extends Migration
{
    private const ROWS = [
        'fish_hatchery_registration' => ['মৎস্য হ্যাচারি নিবন্ধন', 'Registration of a fish hatchery', 12, '60, 45, 30, 7', 257],
        'fish_farm_registration' => ['মৎস্য খামার নিবন্ধন', 'Registration of a fish farm', null, '60, 30, 7, 1', 258],
    ];

    public function up(): void
    {
        foreach (self::ROWS as $key => [$bn, $en, $months, $remind, $sort]) {
            if (DB::table('document_types')->where('key', $key)->exists()) {
                continue;
            }

            DB::table('document_types')->insert([
                'id' => (string) Str::uuid7(), 'key' => $key, 'name_bn' => $bn, 'name_en' => $en, 'group_key' => 'licence', 'owner_kinds' => json_encode(['business']), 'business_types' => json_encode(['fish']),
                'has_expiry' => true, 'validity_months' => $months, 'remind_days' => $remind, 'asks_number' => true, 'sort' => $sort, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // A type papers already have stays: without it they would lose their name.
        DB::table('document_types')->whereIn('key', array_keys(self::ROWS))->whereNotIn('key', DB::table('documents')->select('kind'))->delete();
    }
};
