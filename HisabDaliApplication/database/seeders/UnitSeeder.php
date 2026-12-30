<?php

namespace Database\Seeders;

use App\Models\Unit;
use Illuminate\Database\Seeder;

/**
 * The platform units from SRS R1 Part 1, "Units and conversions" (M04.03).
 * Running it again changes nothing that is already there (matched by key).
 * Conversion factors (1 মণ = 40 kg ...) belong to unit_conversions, a later step.
 */
class UnitSeeder extends Seeder
{
    public function run(): void
    {
        // key, name_bn, name_en, symbol_bn, symbol_en, dimension, is_base
        $units = [
            ['kg', 'কেজি', 'kg', 'কেজি', 'kg', 'mass', true],
            ['gram', 'গ্রাম', 'gram', 'গ্রা', 'g', 'mass', false],
            ['maund', 'মণ', 'maund', 'মণ', 'md', 'mass', false],
            ['quintal', 'কুইন্টাল', 'quintal', 'কুই', 'q', 'mass', false],
            ['ton', 'টন', 'tonne', 'টন', 't', 'mass', false],
            ['decimal', 'শতাংশ', 'decimal', 'শতাংশ', 'dec', 'area', true],
            ['acre', 'একর', 'acre', 'একর', 'ac', 'area', false],
            ['hectare', 'হেক্টর', 'hectare', 'হে', 'ha', 'area', false],
            ['sqft', 'বর্গফুট', 'sq ft', 'ব.ফু', 'sq ft', 'area', false],
            ['katha', 'কাঠা', 'katha', 'কাঠা', 'katha', 'area', false],
            ['bigha', 'বিঘা', 'bigha', 'বিঘা', 'bigha', 'area', false],
            ['piece', 'পিস', 'piece', 'পিস', 'pc', 'count', true],
            ['hali', 'হালি', 'hali', 'হালি', 'hali', 'count', false],
            ['dozen', 'ডজন', 'dozen', 'ডজন', 'doz', 'count', false],
            ['litre', 'লিটার', 'litre', 'লি', 'L', 'volume', true],
            ['ml', 'মিলি', 'ml', 'মিলি', 'ml', 'volume', false],
            ['hour', 'ঘণ্টা', 'hour', 'ঘণ্টা', 'h', 'time', true],
            ['day', 'দিন', 'day', 'দিন', 'day', 'labour', true],
            ['half_day', 'আধা দিন', 'half day', 'আধা দিন', 'half day', 'labour', false],
            ['bag', 'বস্তা', 'bag', 'বস্তা', 'bag', 'package', false],
            ['packet', 'প্যাকেট', 'packet', 'প্যাকেট', 'pkt', 'package', false],
            // Batch 28 (M45.04): sand, stone and earth of a contractor. Beside the bag: an item kept by the kilo says how many kilos a cubic foot is.
            // Batch 29 (M46.04): paper by the sheet and the ream; an item with reams of another size says so itself.
            ['sheet', 'শিট (তা)', 'sheet', 'শিট', 'sheet', 'count', false],
            ['ream', 'রিম', 'ream', 'রিম', 'ream', 'count', false],
            ['cft', 'ঘনফুট (CFT)', 'cubic foot (CFT)', 'ঘনফুট', 'cft', 'package', false],
            // Batch 37 (M62): cloth sold by the yard.
            ['yard', 'গজ', 'yard', 'গজ', 'yd', 'package', false],
            // Batch 38 (M64.01): bricks by the thousand; rod, tin, pipe and wood by the foot, bundle or box: how much one is, an item says itself.
            ['thousand', 'হাজার', 'thousand', 'হাজার', 'thousand', 'count', false],
            ['foot', 'ফুট', 'foot', 'ফুট', 'ft', 'package', false],
            ['bundle', 'বান্ডিল', 'bundle', 'বান্ডিল', 'bundle', 'package', false],
            ['box', 'বক্স', 'box', 'বক্স', 'box', 'package', false],
            // Batch 46: tablets by the strip (M83.03; how many pieces, an item says itself), food by the plate (M82.01).
            ['strip', 'পাতা', 'strip', 'পাতা', 'strip', 'package', false],
            ['plate', 'প্লেট', 'plate', 'প্লেট', 'plate', 'package', false],
        ];

        $sort = [];

        foreach ($units as [$key, $nameBn, $nameEn, $symbolBn, $symbolEn, $dimension, $isBase]) {
            $sort[$dimension] = ($sort[$dimension] ?? 0) + 10;

            Unit::firstOrCreate(['key' => $key], [
                'name_bn' => $nameBn,
                'name_en' => $nameEn,
                'symbol_bn' => $symbolBn,
                'symbol_en' => $symbolEn,
                'dimension' => $dimension,
                'is_base' => $isBase,
                'sort' => $sort[$dimension],
            ]);
        }
    }
}
