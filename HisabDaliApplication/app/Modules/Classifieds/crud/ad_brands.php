<?php

// M80.01 Brands a poster can pick, for one category each (Honda of
// motorcycles and Honda of cars are two rows). A brand of a main category
// can be picked in all its sub-categories.
// Generated with: php artisan hisab:crud ad_brands. Hand-added after
// generating (keep when regenerating): the tabs, the category filter, the
// name is unique in its category, one in use is switched off and not
// deleted, audit.

return [
    'model' => 'AdBrand',
    'table' => 'ad_brands',
    'route' => 'ad_brands',
    'area' => 'admin',
    'module' => 'M80.01',
    'permission' => 'admin.ad_setup',
    'menu' => false,
    'order_by' => ['name_en' => 'asc'],

    'fields' => [
        'ad_category_id' => ['type' => 'relation', 'model' => 'AdCategory', 'table' => 'ad_categories', 'required' => true, 'editable' => false],
        'name_en' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'name_bn' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'is_active' => ['type' => 'boolean', 'default' => true, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বিজ্ঞাপনের ব্র্যান্ড',
            'singular' => 'ব্র্যান্ড',
            'fields' => ['ad_category_id' => 'ক্যাটাগরি', 'name_en' => 'নাম (ইংরেজি)', 'name_bn' => 'নাম (বাংলা)', 'is_active' => 'চালু'],
            'help' => ['is_active' => 'টিক তুলে দিলে নতুন করে বাছা যাবে না। আগের বিজ্ঞাপন যেমন ছিল থাকবে।'],
        ],
        'en' => [
            'title' => 'Brands for ads',
            'singular' => 'Brand',
            'fields' => ['ad_category_id' => 'Category', 'name_en' => 'Name (English)', 'name_bn' => 'Name (Bangla)', 'is_active' => 'On'],
            'help' => ['is_active' => 'Off: nobody can pick it any more. Ads already posted stay as they are.'],
        ],
    ],

    'examples' => [
        ['name_en' => 'Zyxbrand', 'name_bn' => 'জাইক্স', 'is_active' => true],
        ['name_en' => 'Qwebrand', 'name_bn' => 'কিউব্র্যান্ড', 'is_active' => true],
    ],
];
