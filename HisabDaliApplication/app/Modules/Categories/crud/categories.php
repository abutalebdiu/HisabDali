<?php

// M04.02 Product categories (SRS R1 Part 2a M04.02, admin page PG-D10).
// One list for the whole platform: businesses pick from it for their
// products, and the shop, ads and services use the same list (Plan M04.02:
// the admin decides in which of the three each category is shown).
// Generated with: php artisan hisab:crud categories. Hand-added after
// generating (keep when regenerating): archive and restore in place of
// delete (a category with active products cannot be archived), the parent
// must be an active top-level category, product count on the list.

return [
    'model' => 'ProductCategory',
    // Used by other modules too (products now; shop, ads and services later), so the model stays in app/Models.
    'shared_model' => true,
    'table' => 'product_categories',
    'route' => 'categories',
    'area' => 'admin',
    'module' => 'M04.02',
    'permission' => 'admin.master_data',
    'order_by' => ['sort' => 'asc', 'name_en' => 'asc'],

    'fields' => [
        // Stable code, never renamed (SRS: ^[a-z][a-z0-9_]*$, up to 40).
        'key' => ['type' => 'code', 'max' => 40, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'name_bn' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        // One level only: a parent is an active top-level category (checked in the Request).
        'parent_id' => ['type' => 'relation', 'model' => 'ProductCategory', 'table' => 'product_categories', 'help' => true],
        'vertical_key' => ['type' => 'select', 'required' => true, 'options' => ['core', 'agri'], 'default' => 'core'],
        'sections' => ['type' => 'checkboxes', 'required' => true, 'options' => ['shop', 'ads', 'services'], 'help' => true],
        // Pesticide: sold online only with a licence (BR-M04.02-06). Copied to the product.
        'is_restricted' => ['type' => 'boolean', 'help' => true, 'list' => false],
        // Fertiliser, seed, pesticide, medicine: the product form asks for a registration number.
        'requires_registration' => ['type' => 'boolean', 'help' => true, 'list' => false],
        // Vehicles and big machines: never in the bag (M15.14, batch 17).
        'is_big' => ['type' => 'boolean', 'help' => true, 'list' => false],
        // The small picture (one emoji) beside the name on the shop pages (M16.01, batch 12).
        'icon' => ['type' => 'text', 'max' => 16, 'help' => true, 'list' => false],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 32767, 'required' => true, 'default' => 0],
        'status' => ['type' => 'select', 'options' => ['active', 'archived'], 'form' => false, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'পণ্যের ক্যাটাগরি',
            'singular' => 'ক্যাটাগরি',
            'fields' => [
                'key' => 'কোড',
                'name_bn' => 'নাম (বাংলা)',
                'name_en' => 'নাম (ইংরেজি)',
                'parent_id' => 'উপরের ক্যাটাগরি',
                'vertical_key' => 'কোন ধরনের ব্যবসার',
                'sections' => 'কোথায় দেখাবে',
                'is_restricted' => 'নিয়ন্ত্রিত পণ্য',
                'requires_registration' => 'নিবন্ধন নম্বর লাগে',
                'is_big' => 'গাড়ি বা বড় যন্ত্র',
                'icon' => 'ছোট ছবি (ইমোজি)',
                'sort' => 'ক্রম',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'vertical_key' => ['core' => 'সব ব্যবসা', 'agri' => 'কৃষি'],
                'sections' => ['shop' => 'দোকান', 'ads' => 'বিজ্ঞাপন', 'services' => 'সেবা'],
                'status' => ['active' => 'চালু', 'archived' => 'আর্কাইভ'],
            ],
            'help' => [
                'key' => 'ছোট হাতের ইংরেজি অক্ষর, সংখ্যা আর _ (যেমন fertilizer)। পরে বদলানো যাবে না।',
                'parent_id' => 'খালি রাখলে এটা নিজেই মূল ক্যাটাগরি। শুধু মূল ক্যাটাগরির নিচে রাখা যায়।',
                'sections' => 'পণ্যের হিসাবে সব ক্যাটাগরি থাকে। এখানে ঠিক করুন অনলাইনে কোন অংশে দেখাবে।',
                'is_restricted' => 'যেমন কীটনাশক: লাইসেন্স ছাড়া অনলাইনে বিক্রি করা যাবে না। পণ্যে নিজে থেকে বসে।',
                'requires_registration' => 'যেমন সার, বীজ, ওষুধ: পণ্য যোগের সময় নিবন্ধন নম্বর চাওয়া হবে।',
                'is_big' => 'টিক দিলে এই ক্যাটাগরির জিনিস ব্যাগে যায় না: ক্রেতা কল করেন, বার্তা দেন বা দেখতে আসেন। নিচের ক্যাটাগরিতেও খাটে।',
                'icon' => 'দোকানের পাতায় ক্যাটাগরির নামের পাশে দেখাবে। একটা ইমোজি দিন, যেমন 🥬।',
            ],
        ],
        'en' => [
            'title' => 'Product categories',
            'singular' => 'Category',
            'fields' => [
                'key' => 'Code',
                'name_bn' => 'Name (Bangla)',
                'name_en' => 'Name (English)',
                'parent_id' => 'Parent category',
                'vertical_key' => 'For which businesses',
                'sections' => 'Where it shows',
                'is_restricted' => 'Restricted product',
                'requires_registration' => 'Needs registration no.',
                'icon' => 'Small picture (emoji)',
                'sort' => 'Sort order',
                'status' => 'Status',
            ],
            'options' => [
                'vertical_key' => ['core' => 'All businesses', 'agri' => 'Agriculture'],
                'sections' => ['shop' => 'Shop', 'ads' => 'Ads', 'services' => 'Services'],
                'status' => ['active' => 'Active', 'archived' => 'Archived'],
            ],
            'help' => [
                'key' => 'Lower-case English letters, digits and _ (for example fertilizer). Cannot be changed later.',
                'parent_id' => 'Leave empty for a top-level category. Only a top-level category can be a parent.',
                'sections' => 'Every category is available for products. Choose where it shows online.',
                'is_restricted' => 'For example pesticide: cannot be sold online without a licence. Copied to the product.',
                'requires_registration' => 'For example fertiliser, seed, medicine: the product form asks for a registration number.',
                'icon' => 'Shows beside the category name on the shop pages. Give one emoji, for example 🥬.',
            ],
        ],
    ],

    // Two valid records for the generated test.
    'examples' => [
        ['key' => 'fertilizer', 'name_bn' => 'সার', 'name_en' => 'Fertiliser', 'vertical_key' => 'agri', 'sections' => ['shop'], 'is_restricted' => false, 'requires_registration' => true, 'icon' => '🧪', 'sort' => 100],
        ['key' => 'pesticide', 'name_bn' => 'কীটনাশক', 'name_en' => 'Pesticide', 'vertical_key' => 'agri', 'sections' => ['shop'], 'is_restricted' => true, 'requires_registration' => true, 'icon' => '🧴', 'sort' => 120],
    ],
];
