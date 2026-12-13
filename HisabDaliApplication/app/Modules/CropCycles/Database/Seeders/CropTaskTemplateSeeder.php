<?php

namespace App\Modules\CropCycles\Database\Seeders;

use App\Models\Crop;
use App\Modules\CropCycles\Models\CropTaskTemplate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Platform crop task lists (M06.04, FR-M06.04-01): approved lists any
 * business may add to a cycle. Days count from the anchor (start, sowing or
 * transplanting); repeating lines give every N days, M times.
 *
 * STAND-IN content: written from general extension advice so the feature
 * can be shown; an agronomist should review the days before launch (the
 * admin approve flow, FR-M06.04-02, is not built yet).
 *
 * Needs CropSeeder (crop keys potato, rice, jute). Safe to run again: a list
 * already there (same crop, season and name, no business) is left alone.
 */
class CropTaskTemplateSeeder extends Seeder
{
    /**
     * crop key, season, name, sowing estimate, transplant estimate, lines:
     * [title, activity type, anchor, offset, every, count, remind, note].
     */
    private const LISTS = [
        ['potato', 'rabi', 'আলু – রবি', 0, null, [
            ['সেচ দিন', 'irrigation', 'sowing', 10, 10, 10, 0, 'মাটি ভেজা থাকলে একটি বাদ দিন'],
            ['বালাইনাশক দেখুন', 'pesticide', 'sowing', 15, 7, 8, 0, 'নাবি ধসা রোগ দেখা দিলে দেরি করবেন না'],
            ['ইউরিয়া দিন ও মাটি তুলুন', 'fertilizer', 'sowing', 25, null, null, 1, null],
            ['আগাছা পরিষ্কার করুন', 'weeding', 'sowing', 35, null, null, 0, null],
            ['তোলার আগে গাছ কেটে দিন', 'other', 'sowing', 85, null, null, 2, 'তোলার ৭–১০ দিন আগে'],
        ]],
        ['rice', 'rabi', 'বোরো ধান – রবি', 0, 35, [
            ['বীজতলায় সেচ দিন', 'irrigation', 'sowing', 3, 5, 6, 0, null],
            ['জমি চাষ দিন', 'land_preparation', 'start', 28, null, null, 2, null],
            ['চারা রোপণ করুন', 'transplanting', 'transplanting', 0, null, null, 1, null],
            ['সেচ দিন', 'irrigation', 'transplanting', 7, 7, 10, 0, 'জমিতে ২–৩ সেমি পানি রাখুন'],
            ['প্রথম কিস্তি ইউরিয়া দিন', 'fertilizer', 'transplanting', 15, null, null, 1, null],
            ['আগাছা পরিষ্কার করুন', 'weeding', 'transplanting', 20, null, null, 0, null],
            ['দ্বিতীয় কিস্তি ইউরিয়া দিন', 'fertilizer', 'transplanting', 35, null, null, 1, null],
            ['বালাইনাশক দেখুন', 'pesticide', 'transplanting', 40, 10, 4, 0, null],
        ]],
        ['rice', 'kharif2', 'আমন ধান – খরিফ-২', 0, 25, [
            ['বীজতলা তৈরি করুন', 'seedbed', 'start', 0, null, null, 1, null],
            ['চারা রোপণ করুন', 'transplanting', 'transplanting', 0, null, null, 1, null],
            ['প্রথম কিস্তি ইউরিয়া দিন', 'fertilizer', 'transplanting', 15, null, null, 1, null],
            ['আগাছা পরিষ্কার করুন', 'weeding', 'transplanting', 25, null, null, 0, null],
            ['বালাইনাশক দেখুন', 'pesticide', 'transplanting', 30, 10, 4, 0, null],
            ['দ্বিতীয় কিস্তি ইউরিয়া দিন', 'fertilizer', 'transplanting', 40, null, null, 1, null],
        ]],
        ['jute', 'kharif1', 'পাট – খরিফ-১', 0, null, [
            ['বীজ বুনুন', 'sowing', 'start', 0, null, null, 1, null],
            ['আগাছা পরিষ্কার করুন', 'weeding', 'sowing', 20, null, null, 0, null],
            ['সেচ দিন', 'irrigation', 'sowing', 25, 15, 3, 0, 'বৃষ্টি হলে বাদ দিন'],
            ['ইউরিয়া দিন', 'fertilizer', 'sowing', 30, null, null, 1, null],
            ['আবার আগাছা পরিষ্কার করুন', 'weeding', 'sowing', 40, null, null, 0, null],
            ['কাটার প্রস্তুতি নিন', 'other', 'sowing', 110, null, null, 3, null],
        ]],
    ];

    public function run(): void
    {
        $crops = Crop::query()->pluck('id', 'key');

        foreach (self::LISTS as [$cropKey, $season, $name, $sowing, $transplant, $lines]) {
            $cropId = $crops[$cropKey] ?? null;

            if ($cropId === null) {
                $this->command?->warn("CropTaskTemplateSeeder: crop {$cropKey} not found; list \"{$name}\" skipped.");

                continue;
            }

            $exists = CropTaskTemplate::query()->whereNull('business_id')
                ->where('crop_id', $cropId)->where('season_key', $season)->where('name', $name)->exists();

            if ($exists) {
                continue;
            }

            DB::transaction(function () use ($cropId, $season, $name, $sowing, $transplant, $lines) {
                $template = new CropTaskTemplate([
                    'business_id' => null,
                    'crop_id' => $cropId,
                    'season_key' => $season,
                    'name' => $name,
                    'sowing_estimate_days' => $sowing,
                    'transplant_estimate_days' => $transplant,
                    'source_note' => 'সাধারণ পরামর্শ (ডেমো)',
                    'status' => CropTaskTemplate::APPROVED,
                ]);
                $template->forceFill(['approved_at' => now()])->save();
                $template->forceFill(['family_id' => $template->getKey()])->save();

                foreach ($lines as $i => [$title, $type, $anchor, $offset, $every, $count, $remind, $note]) {
                    $template->lines()->create([
                        'line_no' => $i + 1,
                        'title' => $title,
                        'activity_type' => $type,
                        'anchor' => $anchor,
                        'offset_days' => $offset,
                        'repeat_every_days' => $every,
                        'repeat_count' => $count,
                        'remind_before_days' => $remind,
                        'note' => $note,
                    ]);
                }
            });
        }
    }
}
