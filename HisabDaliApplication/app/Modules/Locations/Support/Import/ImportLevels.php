<?php

namespace App\Modules\Locations\Support\Import;

use App\Models\Union;
use App\Models\Upazila;
use App\Models\Village;

/**
 * M03.05 What a file can bring: one level a file, the kinds a row of it may
 * have, the table, and what may stand above it (FR-M03.02-01, FR-M03.03-01,
 * FR-M03.04-01). Divisions and districts are not here: other parts of the
 * app know them by a fixed key, so they are changed by hand. Wards are those
 * of a city corporation, as on the admin pages. Added by hand (batch 50).
 */
final class ImportLevels
{
    /** level => [model, kinds of a row, level above, kinds above] */
    public const ALL = [
        'upazila' => [Upazila::class, ['upazila', 'city_corporation'], 'district', []],
        'thana' => [Upazila::class, ['thana'], 'district', []],
        'union' => [Union::class, ['union'], 'upazila', ['upazila']],
        'pourashava' => [Union::class, ['pourashava'], 'upazila', ['upazila']],
        'ward' => [Union::class, ['ward'], 'upazila', ['city_corporation']],
        'village' => [Village::class, ['village'], 'union', ['union', 'ward']],
        'mahalla' => [Village::class, ['mahalla'], 'union', ['ward', 'pourashava']],
    ];

    /** The columns of a file, as in the SRS, and two of ours at the end. */
    public const COLUMNS = ['type', 'geo_code', 'parent_geo_code', 'parent_name_bn', 'name_bn', 'name_en', 'lat', 'lng', 'valid_from', 'district_geo_code', 'police'];

    /** Example rows of the sample files. Not real places or codes. */
    public const SAMPLES = [
        'upazila' => [['upazila', '999901', '9999', '', 'নমুনা উপজেলা', 'Sample Upazila', '24.851234', '89.371234', '2026-07-01', '', ''], ['city_corporation', '', '9999', '', 'নমুনা সিটি কর্পোরেশন', 'Sample City Corporation', '', '', '', '', '']],
        'thana' => [['thana', '', '9999', '', 'নমুনা থানা', 'Sample Thana', '', '', '', '', 'DMP']],
        'union' => [['union', '99990101', '999901', '', 'নমুনা ইউনিয়ন', 'Sample Union', '', '', '', '', ''], ['union', '', '', 'নমুনা উপজেলা', 'আরেকটি ইউনিয়ন', 'Another Union', '', '', '', '9999', '']],
        'pourashava' => [['pourashava', '99990190', '999901', 'নমুনা উপজেলা', 'নমুনা পৌরসভা', 'Sample Pourashava', '', '', '', '9999', '']],
        'ward' => [['ward', '', '', 'নমুনা সিটি কর্পোরেশন', 'ওয়ার্ড ১', 'Ward 1', '', '', '', '9999', '']],
        'village' => [['village', '', '99990101', '', 'চরপাড়া', 'Charpara', '24.851234', '89.371234', '2026-07-01', '', ''], ['village', '', '', 'নমুনা ইউনিয়ন', 'উত্তরপাড়া', 'Uttarpara', '', '', '', '9999', '']],
        'mahalla' => [['mahalla', '', '', 'নমুনা পৌরসভা', 'বাজারপাড়া', 'Bazarpara', '', '', '', '9999', '']],
    ];

    /** @return array<string, string> level => words, for the form */
    public static function options(): array
    {
        return collect(self::ALL)->map(fn ($v, string $level) => __('location_imports.levels.'.$level))->all();
    }

    /** Levels a file of this level may be limited to, from the top. @return list<string> */
    public static function scopes(string $level): array
    {
        return match (self::ALL[$level][2] ?? null) {
            'district' => ['division', 'district'],
            'upazila' => ['division', 'district', 'upazila'],
            'union' => ['division', 'district', 'upazila', 'union'],
            default => [],
        };
    }
}
