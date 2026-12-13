<?php

namespace App\Modules\Categories\Database\Seeders;

use App\Models\ProductCategory;
use Illuminate\Database\Seeder;

/**
 * Starting product categories (M04.02). The HisabDali admin keeps this list
 * at /admin/categories (PG-D10). Running it again changes nothing already
 * there (matched by key). Sections: where the category shows online.
 */
class ProductCategorySeeder extends Seeder
{
    public function run(): void
    {
        // key, name_bn, name_en, vertical, restricted, needs registration, sections
        $categories = [
            ['grocery', 'মুদি ও খাদ্য', 'Grocery and food', 'core', false, false, ['shop']],
            ['drinks', 'পানীয় ও স্ন্যাক্স', 'Drinks and snacks', 'core', false, false, ['shop']],
            ['personal_care', 'প্রসাধনী ও পরিচ্ছন্নতা', 'Personal care and cleaning', 'core', false, false, ['shop']],
            ['clothing', 'কাপড় ও জুতা', 'Clothing and shoes', 'core', false, false, ['shop', 'ads']],
            ['electronics', 'ইলেকট্রনিক্স ও মোবাইল', 'Electronics and mobile', 'core', false, false, ['shop', 'ads']],
            ['hardware', 'হার্ডওয়্যার ও নির্মাণসামগ্রী', 'Hardware and building', 'core', false, false, ['shop', 'ads']],
            ['stationery', 'স্টেশনারি ও বই', 'Stationery and books', 'core', false, false, ['shop', 'ads']],
            ['spare_parts', 'যন্ত্রাংশ', 'Spare parts', 'core', false, false, ['shop', 'ads']],
            ['medicine', 'ওষুধ', 'Medicine', 'core', false, true, ['shop']],
            ['fertilizer', 'সার', 'Fertiliser', 'agri', false, true, ['shop']],
            ['seed', 'বীজ', 'Seed', 'agri', false, true, ['shop']],
            ['pesticide', 'কীটনাশক', 'Pesticide', 'agri', true, true, ['shop']],
            ['feed', 'পশু ও মাছের খাদ্য', 'Animal and fish feed', 'agri', false, false, ['shop']],
            ['service', 'সেবা', 'Service', 'core', false, false, ['services']],
            ['other', 'অন্যান্য', 'Other', 'core', false, false, ['shop', 'ads']],
        ];

        foreach ($categories as $i => [$key, $bn, $en, $vertical, $restricted, $registration, $sections]) {
            ProductCategory::firstOrCreate(['key' => $key], [
                'name_bn' => $bn,
                'name_en' => $en,
                'vertical_key' => $vertical,
                'is_restricted' => $restricted,
                'requires_registration' => $registration,
                'sections' => $sections,
                'sort' => ($i + 1) * 10,
            ]);
        }
    }
}
