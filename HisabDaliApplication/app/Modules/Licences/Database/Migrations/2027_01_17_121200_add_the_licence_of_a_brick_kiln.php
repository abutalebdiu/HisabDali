<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M72.05 (batch 43): the catalog of papers knows the licence of a brick kiln.
 * 36 months: ইট প্রস্তুত ও ভাটা স্থাপন (নিয়ন্ত্রণ) আইন ২০১৩, section 9(5). A type
 * an admin made under the same key stays as it is.
 */
return new class extends Migration
{
    private const KEY = 'kiln_license';

    public function up(): void
    {
        if (DB::table('document_types')->where('key', self::KEY)->exists()) {
            return;
        }

        DB::table('document_types')->insert([
            'id' => (string) Str::uuid7(), 'key' => self::KEY, 'name_bn' => 'ইটভাটার লাইসেন্স (জেলা প্রশাসক)', 'name_en' => 'Licence of a brick kiln (Deputy Commissioner)', 'group_key' => 'licence', 'owner_kinds' => json_encode(['business']), 'business_types' => json_encode(['brick']),
            'has_expiry' => true, 'validity_months' => 36, 'remind_days' => '60, 30, 7, 1', 'asks_number' => true, 'sort' => 256, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // A type papers already have stays: without it they would lose their name.
        DB::table('document_types')->where('key', self::KEY)->whereNotIn('key', DB::table('documents')->select('kind'))->delete();
    }
};
