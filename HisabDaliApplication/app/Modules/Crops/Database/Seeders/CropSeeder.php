<?php

namespace App\Modules\Crops\Database\Seeders;

use App\Models\Crop;
use App\Models\CropVariety;
use App\Models\Season;
use App\Models\Unit;
use Illuminate\Database\Seeder;

/**
 * M04.01 Seasons, and common Bangladesh crops with a few well-known
 * varieties each (BRRI, BARI, BINA, BJRI releases and local names). A
 * sample to start with; the full list waits on OI-24 (DAE and BRRI lists).
 * Days to harvest are typical values. Running it again changes nothing
 * already there (matched by key, and by crop and name). Needs UnitSeeder first.
 */
class CropSeeder extends Seeder
{
    public function run(): void
    {
        $this->seasons();
        $this->crops();
    }

    private function seasons(): void
    {
        // key, name_bn, name_en, kind, main_key, start month, end month (1 = বৈশাখ), note
        $seasons = [
            ['rabi', 'রবি', 'Rabi', 'main', null, 7, 11, 'শীতের মৌসুম: কার্তিক থেকে ফাল্গুন (মোটামুটি ১৬ অক্টোবর–১৫ মার্চ)।'],
            ['kharif1', 'খরিফ-১', 'Kharif-1', 'main', null, 12, 3, 'গ্রীষ্মের মৌসুম: চৈত্র থেকে আষাঢ় (মোটামুটি ১৬ মার্চ–১৫ জুলাই)।'],
            ['kharif2', 'খরিফ-২', 'Kharif-2', 'main', null, 4, 6, 'বর্ষার মৌসুম: শ্রাবণ থেকে আশ্বিন (মোটামুটি ১৬ জুলাই–১৫ অক্টোবর)।'],
            ['boro', 'বোরো', 'Boro', 'rice', 'rabi', 8, 1, 'অগ্রহায়ণ-পৌষে বীজতলা, পৌষ-মাঘে রোপণ, বৈশাখে কাটা।'],
            ['aus', 'আউশ', 'Aus', 'rice', 'kharif1', 12, 4, 'চৈত্র-বৈশাখে বোনা, আষাঢ়-শ্রাবণে কাটা।'],
            ['aman', 'আমন', 'Aman', 'rice', 'kharif2', 3, 8, 'আষাঢ়-শ্রাবণে রোপণ, কার্তিক-অগ্রহায়ণে কাটা।'],
        ];

        foreach ($seasons as $i => [$key, $bn, $en, $kind, $main, $start, $end, $note]) {
            if (Season::where('key', $key)->exists()) {
                continue;
            }

            (new Season)->forceFill([
                'key' => $key,
                'name_bn' => $bn,
                'name_en' => $en,
                'kind' => $kind,
                'main_key' => $main,
                'start_month' => $start,
                'end_month' => $end,
                'notes' => $note,
                'sort' => ($i + 1) * 10,
            ])->save();
        }
    }

    private function crops(): void
    {
        $units = Unit::query()->pluck('id', 'key');

        // key, name_bn, name_en, group, unit key, seasons, varieties [name_bn, name_en / short code, days, seasons]
        $crops = [
            ['rice', 'ধান', 'Rice', 'rice', 'kg', ['rabi', 'kharif1', 'kharif2'], [
                ['ব্রি ধান ২৮', 'BRRI dhan28', 140, ['rabi']],
                ['ব্রি ধান ২৯', 'BRRI dhan29', 160, ['rabi']],
                ['ব্রি ধান ৮৯', 'BRRI dhan89', 155, ['rabi']],
                ['ব্রি ধান ৪৮', 'BRRI dhan48', 110, ['kharif1']],
                ['ব্রি ধান ৪৯', 'BRRI dhan49', 135, ['kharif2']],
                ['বিনা ধান-৭', 'BINA dhan-7', 115, ['kharif2']],
                ['স্বর্ণা', 'Swarna', 145, ['kharif2']],
            ]],
            ['wheat', 'গম', 'Wheat', 'grain', 'kg', ['rabi'], [
                ['বারি গম ৩৩', 'BARI Gom 33', 110, ['rabi']],
                ['বারি গম ৩০', 'BARI Gom 30', 105, ['rabi']],
            ]],
            ['maize', 'ভুট্টা', 'Maize', 'grain', 'kg', ['rabi', 'kharif1'], [
                ['বারি হাইব্রিড ভুট্টা ৯', 'BARI Hybrid Maize 9', 145, ['rabi']],
                ['বারি হাইব্রিড ভুট্টা ৭', 'BARI Hybrid Maize 7', 140, ['rabi', 'kharif1']],
            ]],
            ['potato', 'আলু', 'Potato', 'tuber', 'kg', ['rabi'], [
                ['বারি আলু-৭ (ডায়মন্ড)', 'BARI Alu-7 (Diamant)', 90, ['rabi']],
                ['বারি আলু-৮ (কার্ডিনাল)', 'BARI Alu-8 (Cardinal)', 90, ['rabi']],
                ['বারি আলু-২৫ (এস্টেরিক্স)', 'BARI Alu-25 (Asterix)', 95, ['rabi']],
            ]],
            ['sweet_potato', 'মিষ্টি আলু', 'Sweet potato', 'tuber', 'kg', ['rabi'], [
                ['বারি মিষ্টি আলু-৮', 'BARI SP-8', 120, ['rabi']],
            ]],
            ['jute', 'পাট', 'Jute', 'fibre', 'kg', ['kharif1'], [
                ['ও-৯৮৯৭ (তোষা)', 'O-9897', 120, ['kharif1']],
                ['বিজেআরআই তোষা পাট-৮ (রবি-১)', 'BJRI Tossa Pat-8 (Robi-1)', 120, ['kharif1']],
                ['সিভিএল-১ (দেশি)', 'CVL-1', 115, ['kharif1']],
            ]],
            ['mustard', 'সরিষা', 'Mustard', 'oilseed', 'kg', ['rabi'], [
                ['বারি সরিষা-১৪', 'BARI Sarisha-14', 80, ['rabi']],
                ['বিনা সরিষা-৯', 'BINA Sarisha-9', 85, ['rabi']],
                ['টরি-৭', 'Tori-7', 75, ['rabi']],
            ]],
            ['sesame', 'তিল', 'Sesame', 'oilseed', 'kg', ['kharif1'], [
                ['বারি তিল-৪', 'BARI Til-4', 90, ['kharif1']],
            ]],
            ['groundnut', 'চিনাবাদাম', 'Groundnut', 'oilseed', 'kg', ['rabi', 'kharif1'], [
                ['বারি চিনাবাদাম-৮', 'BARI Chinabadam-8', 140, ['rabi']],
            ]],
            ['lentil', 'মসুর ডাল', 'Lentil', 'pulse', 'kg', ['rabi'], [
                ['বারি মসুর-৮', 'BARI Masur-8', 105, ['rabi']],
                ['বারি মসুর-৬', 'BARI Masur-6', 100, ['rabi']],
            ]],
            ['mungbean', 'মুগ ডাল', 'Mungbean', 'pulse', 'kg', ['kharif1'], [
                ['বারি মুগ-৬', 'BARI Mung-6', 60, ['kharif1']],
            ]],
            ['grass_pea', 'খেসারি', 'Grass pea', 'pulse', 'kg', ['rabi'], [
                ['বারি খেসারি-৩', 'BARI Khesari-3', 110, ['rabi']],
            ]],
            ['onion', 'পেঁয়াজ', 'Onion', 'spice', 'kg', ['rabi', 'kharif1'], [
                ['বারি পেঁয়াজ-১', 'BARI Piaz-1', 110, ['rabi']],
                ['বারি পেঁয়াজ-৫ (গ্রীষ্মকালীন)', 'BARI Piaz-5', 95, ['kharif1']],
            ]],
            ['garlic', 'রসুন', 'Garlic', 'spice', 'kg', ['rabi'], [
                ['বারি রসুন-১', 'BARI Rosun-1', 140, ['rabi']],
            ]],
            ['chilli', 'মরিচ', 'Chilli', 'spice', 'kg', ['rabi', 'kharif1'], [
                ['বারি মরিচ-১', 'BARI Morich-1', 150, ['rabi']],
            ]],
            ['turmeric', 'হলুদ', 'Turmeric', 'spice', 'kg', ['kharif1'], [
                ['বারি হলুদ-৫', 'BARI Holud-5', 300, ['kharif1']],
            ]],
            ['ginger', 'আদা', 'Ginger', 'spice', 'kg', ['kharif1'], []],
            ['brinjal', 'বেগুন', 'Brinjal', 'vegetable', 'kg', ['rabi', 'kharif1', 'kharif2'], [
                ['বারি বিটি বেগুন-২ (উত্তরা)', 'BARI Bt Begun-2 (Uttara)', 150, ['rabi']],
                ['বারি বেগুন-৮', 'BARI Begun-8', 140, ['rabi', 'kharif1']],
            ]],
            ['tomato', 'টমেটো', 'Tomato', 'vegetable', 'kg', ['rabi'], [
                ['বারি টমেটো-১৪', 'BARI Tomato-14', 100, ['rabi']],
                ['বারি টমেটো-২ (রতন)', 'BARI Tomato-2 (Ratan)', 100, ['rabi']],
            ]],
            ['cabbage', 'বাঁধাকপি', 'Cabbage', 'vegetable', 'kg', ['rabi'], [
                ['অ্যাটলাস-৭০', 'Atlas-70', 90, ['rabi']],
            ]],
            ['cauliflower', 'ফুলকপি', 'Cauliflower', 'vegetable', 'kg', ['rabi'], [
                ['বারি ফুলকপি-১ (রূপা)', 'BARI Fulkopi-1 (Rupa)', 85, ['rabi']],
            ]],
            ['pumpkin', 'মিষ্টি কুমড়া', 'Pumpkin', 'vegetable', 'kg', ['rabi', 'kharif1'], [
                ['বারি মিষ্টি কুমড়া-১', 'BARI Misti Kumra-1', 110, ['rabi', 'kharif1']],
            ]],
            ['bitter_gourd', 'করলা', 'Bitter gourd', 'vegetable', 'kg', ['kharif1'], [
                ['বারি করলা-১', 'BARI Korola-1', 90, ['kharif1']],
            ]],
            ['cucumber', 'শসা', 'Cucumber', 'vegetable', 'kg', ['kharif1'], []],
            ['red_amaranth', 'লাল শাক', 'Red amaranth', 'vegetable', 'kg', ['rabi', 'kharif1'], [
                ['বারি লালশাক-১', 'BARI Lalshak-1', 30, ['rabi', 'kharif1']],
            ]],
            ['banana', 'কলা', 'Banana', 'fruit', 'dozen', [], [
                ['সবরি', 'Sabri', 330, []],
                ['অমৃতসাগর', 'Amritasagar', 330, []],
            ]],
            ['mango', 'আম', 'Mango', 'fruit', 'kg', [], [
                ['হিমসাগর', 'Himsagar', null, []],
                ['ল্যাংড়া', 'Langra', null, []],
                ['বারি আম-৩ (আম্রপালি)', 'BARI Aam-3 (Amrapali)', null, []],
            ]],
            ['jackfruit', 'কাঁঠাল', 'Jackfruit', 'fruit', 'piece', [], []],
            ['sugarcane', 'আখ', 'Sugarcane', 'other', 'kg', ['rabi'], [
                ['ঈশ্বরদী ৪০', 'Isd 40', 365, ['rabi']],
            ]],
        ];

        foreach ($crops as $i => [$key, $bn, $en, $group, $unitKey, $seasons, $varieties]) {
            $unitId = $units[$unitKey] ?? $units['kg'] ?? null;

            if ($unitId === null) {
                // UnitSeeder has not run.
                return;
            }

            $crop = Crop::firstOrCreate(['key' => $key], [
                'name_bn' => $bn,
                'name_en' => $en,
                'crop_group' => $group,
                'default_unit_id' => $unitId,
                'seasons' => $seasons,
                'sort' => ($i + 1) * 10,
            ]);

            foreach ($varieties as $j => [$vbn, $ven, $days, $vseasons]) {
                if ($crop->varieties()->where('name_bn', $vbn)->exists()) {
                    continue;
                }

                $variety = new CropVariety([
                    'name_bn' => $vbn,
                    'name_en' => $ven,
                    'short_code' => $ven,
                    'duration_days' => $days,
                    'seasons' => $vseasons,
                    'sort' => ($j + 1) * 10,
                ]);
                $variety->crop()->associate($crop);
                $variety->save();
            }
        }
    }
}
