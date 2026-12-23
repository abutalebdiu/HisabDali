<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M44.02 / M34.01 (batch 27): the file of a traveller's paper is kept
 * encrypted ("sealed"), and the catalog of papers knows a passport, a visa,
 * a vaccine certificate and the four registrations of a travel agency. A
 * type an admin made under the same key stays as it is.
 */
return new class extends Migration
{
    /** key => [name bn, name en, group, owner kinds, business types, remind days, asks number, note bn, note en, sort] */
    private const TYPES = [
        'travel_agency_licence' => ['ট্রাভেল এজেন্সির নিবন্ধন সনদ', 'Travel agency registration', 'licence', ['business'], ['travel'], '60, 30, 7, 1', true, null, null, 230],
        'tour_operator_licence' => ['ট্যুর অপারেটরের নিবন্ধন সনদ', 'Tour operator registration', 'licence', ['business'], ['travel'], '60, 30, 7, 1', true, null, null, 231],
        'hajj_licence' => ['হজ লাইসেন্স', 'Hajj licence', 'licence', ['business'], ['travel'], '60, 30, 7, 1', true, null, null, 232],
        'umrah_licence' => ['ওমরাহ লাইসেন্স', 'Umrah licence', 'licence', ['business'], ['travel'], '60, 30, 7, 1', true, null, null, 233],
        'passport' => ['পাসপোর্ট', 'Passport', 'person', ['traveller'], null, '180, 60, 30, 7', false, 'নম্বর এখানে লিখবেন না। নম্বর যাত্রীর পাতায় আলাদা করে গোপন রাখা হয়।', 'Do not write the number here. It is kept apart, on the page of the traveller.', 240],
        'visa' => ['ভিসা', 'Visa', 'person', ['traveller'], null, '30, 7, 1', false, 'নম্বর এখানে লিখবেন না। নম্বর যাত্রীর পাতায় আলাদা করে গোপন রাখা হয়।', 'Do not write the number here. It is kept apart, on the page of the traveller.', 241],
        'vaccine_certificate' => ['টিকার সনদ', 'Vaccine certificate', 'person', ['traveller'], null, '60, 30, 7', false, null, null, 242],
    ];

    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            // The bytes of the file are encrypted; only DocumentStore::read() opens it.
            $table->boolean('sealed')->default(false);
        });

        foreach (self::TYPES as $key => [$bn, $en, $group, $owners, $types, $days, $number, $noteBn, $noteEn, $sort]) {
            if (DB::table('document_types')->where('key', $key)->exists()) {
                continue;
            }

            DB::table('document_types')->insert([
                'id' => (string) Str::uuid7(), 'key' => $key, 'name_bn' => $bn, 'name_en' => $en, 'group_key' => $group, 'owner_kinds' => json_encode($owners), 'business_types' => $types === null ? null : json_encode($types),
                'has_expiry' => true, 'validity_months' => null, 'remind_days' => $days, 'asks_number' => $number, 'note_bn' => $noteBn, 'note_en' => $noteEn, 'sort' => $sort, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // A type papers already have stays: without it they would lose their name.
        DB::table('document_types')->whereIn('key', array_keys(self::TYPES))->whereNotIn('key', DB::table('documents')->select('kind'))->delete();
        Schema::table('documents', fn (Blueprint $table) => $table->dropColumn('sealed'));
    }
};
