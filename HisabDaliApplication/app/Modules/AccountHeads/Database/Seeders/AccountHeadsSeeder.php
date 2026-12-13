<?php

namespace App\Modules\AccountHeads\Database\Seeders;

use App\Models\Unit;
use App\Modules\AccountHeads\Models\ActivityType;
use App\Modules\AccountHeads\Models\DefaultHead;
use App\Modules\Ledger\Support\ChartTemplates;
use Illuminate\Database\Seeder;

/**
 * M04.04 platform master data: the activity types (SRS M04.04 seed list)
 * and the default income and expense headings of every chart template
 * (the non-system headings of ChartTemplates). Safe to run again: rows
 * are matched by key, and by template + code; names an admin changed are
 * kept. Run after UnitSeeder.
 */
class AccountHeadsSeeder extends Seeder
{
    /** key, Bangla, English, module, unit key, plannable, needs title */
    private const ACTIVITIES = [
        ['land_preparation', 'জমি চাষ ও প্রস্তুতি', 'Land preparation', 'M06', 'decimal', true, false],
        ['seedbed', 'বীজতলা তৈরি', 'Seedbed', 'M06', 'decimal', true, false],
        ['sowing', 'বীজ বোনা', 'Sowing', 'M06', 'decimal', true, false],
        ['transplanting', 'চারা রোপণ', 'Transplanting', 'M06', 'decimal', true, false],
        ['irrigation', 'সেচ', 'Irrigation', 'M06', 'hour', true, false],
        ['fertilizer', 'সার দেওয়া', 'Fertiliser', 'M06', null, true, false],
        ['pesticide', 'বালাইনাশক দেওয়া', 'Pesticide', 'M06', null, true, false],
        ['weeding', 'নিড়ানি', 'Weeding', 'M06', null, true, false],
        ['labour_attendance', 'শ্রমিকের হাজিরা', 'Labour attendance', 'M07', 'day', false, false],
        ['machine_use', 'যন্ত্র ব্যবহার', 'Machine use', 'M07', 'hour', false, false],
        ['other', 'অন্যান্য কাজ', 'Other work', 'M06', null, true, true],
    ];

    public function run(): void
    {
        $units = Unit::query()->pluck('id', 'key');

        foreach (self::ACTIVITIES as $sort => [$key, $bn, $en, $module, $unit, $plannable, $needsTitle]) {
            ActivityType::firstOrCreate(['key' => $key], [
                'name_bn' => $bn,
                'name_en' => $en,
                'module' => $module,
                'default_unit_id' => $unit ? ($units[$unit] ?? null) : null,
                'plannable' => $plannable,
                'needs_title' => $needsTitle,
                'sort' => ($sort + 1) * 10,
            ]);
        }

        foreach (ChartTemplates::keys() as $template) {
            foreach (ChartTemplates::headings($template) as $row) {
                if ($row['is_system']) {
                    continue; // required headings stay in the code template
                }

                DefaultHead::firstOrCreate(['template_key' => $template, 'code' => $row['code']], [
                    'account_type' => $row['type'],
                    'name_bn' => $row['name_bn'],
                    'name_en' => $row['name_en'],
                    'sort' => $row['sort'],
                ]);
            }
        }
    }
}
