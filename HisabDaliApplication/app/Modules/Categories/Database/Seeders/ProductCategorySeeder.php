<?php

namespace App\Modules\Categories\Database\Seeders;

use App\Models\ProductCategory;
use Illuminate\Database\Seeder;

/**
 * Starting product categories (M04.02). The HisabDali admin keeps this list
 * at /admin/categories (PG-D10). Running it again changes nothing already
 * there (matched by key). Sections: where the category shows online.
 *
 * Batch 12 (M16.01) added the food, home and farm categories the shop is
 * sorted by and the small pictures. The first ones keep their old place in
 * the list (tens), the new ones stand between them, so an old and a new
 * database show the same order.
 */
class ProductCategorySeeder extends Seeder
{
    public function run(): void
    {
        // key, icon, name_bn, name_en, vertical, restricted, needs registration, sections, sort
        $categories = [
            ['grocery', '🛒', 'মুদি ও খাদ্য', 'Grocery and food', 'core', false, false, ['shop'], 10],
            ['rice_grain', '🍚', 'চাল ও ডাল', 'Rice and lentils', 'core', false, false, ['shop'], 11],
            ['vegetables', '🥬', 'শাকসবজি', 'Vegetables', 'core', false, false, ['shop'], 12],
            ['fruits', '🥭', 'ফলমূল', 'Fruits', 'core', false, false, ['shop'], 13],
            ['fish_meat', '🐟', 'মাছ ও মাংস', 'Fish and meat', 'core', false, false, ['shop'], 14],
            ['dairy_eggs', '🥚', 'দুধ ও ডিম', 'Milk and eggs', 'core', false, false, ['shop'], 15],
            ['snacks', '🍬', 'মিষ্টি ও নাস্তা', 'Sweets and snacks', 'core', false, false, ['shop'], 16],
            ['drinks', '🥤', 'পানীয় ও স্ন্যাক্স', 'Drinks and snacks', 'core', false, false, ['shop'], 20],
            ['personal_care', '🧴', 'প্রসাধনী ও পরিচ্ছন্নতা', 'Personal care and cleaning', 'core', false, false, ['shop'], 30],
            ['household', '🧹', 'ঘরের জিনিস', 'Household', 'core', false, false, ['shop', 'ads'], 35],
            ['clothing', '👗', 'কাপড় ও জুতা', 'Clothing and shoes', 'core', false, false, ['shop', 'ads'], 40],
            ['electronics', '🔌', 'ইলেকট্রনিক্স ও মোবাইল', 'Electronics and mobile', 'core', false, false, ['shop', 'ads'], 50],
            ['hardware', '🔨', 'হার্ডওয়্যার ও নির্মাণসামগ্রী', 'Hardware and building', 'core', false, false, ['shop', 'ads'], 60],
            ['stationery', '📚', 'স্টেশনারি ও বই', 'Stationery and books', 'core', false, false, ['shop', 'ads'], 70],
            ['crafts', '🧶', 'হস্তশিল্প', 'Handicrafts', 'core', false, false, ['shop'], 75],
            ['spare_parts', '⚙️', 'যন্ত্রাংশ', 'Spare parts', 'core', false, false, ['shop', 'ads'], 80],
            ['vehicles', '🚚', 'যানবাহন', 'Vehicles', 'core', false, false, ['shop', 'ads'], 85],
            ['medicine', '💊', 'ওষুধ', 'Medicine', 'core', false, true, ['shop'], 90],
            ['fertilizer', '🧪', 'সার', 'Fertiliser', 'agri', false, true, ['shop'], 100],
            ['seed', '🌱', 'বীজ', 'Seed', 'agri', false, true, ['shop'], 110],
            ['pesticide', '🐛', 'কীটনাশক', 'Pesticide', 'agri', true, true, ['shop'], 120],
            ['feed', '🌾', 'পশু ও মাছের খাদ্য', 'Animal and fish feed', 'agri', false, false, ['shop'], 130],
            ['farm_tools', '🧺', 'কৃষি সরঞ্জাম', 'Farm tools', 'agri', false, false, ['shop', 'ads'], 135],
            ['service', '🛠️', 'সেবা', 'Service', 'core', false, false, ['services'], 140],
            ['other', '🛍️', 'অন্যান্য', 'Other', 'core', false, false, ['shop', 'ads'], 150],
        ];

        foreach ($categories as [$key, $icon, $bn, $en, $vertical, $restricted, $registration, $sections, $sort]) {
            ProductCategory::firstOrCreate(['key' => $key], [
                'name_bn' => $bn,
                'name_en' => $en,
                'icon' => $icon,
                'vertical_key' => $vertical,
                'is_restricted' => $restricted,
                'requires_registration' => $registration,
                // Never in the bag (M15.14).
                'is_big' => $key === 'vehicles',
                'sections' => $sections,
                'sort' => $sort,
            ]);
        }
    }
}
