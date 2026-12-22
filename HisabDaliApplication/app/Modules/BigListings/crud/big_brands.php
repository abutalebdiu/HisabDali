<?php

// M15.14 Brands of vehicles and big machines (Tata, Toyota, Bajaj …): the
// seller picks one or writes another; buyers filter by those on this list.
// Generated with: php artisan hisab:crud big_brands. Hand-added after
// generating (keep when regenerating): the tabs of the pages of big things,
// the keys of this page (admin.big_listing.view and .update), audit.

return [
    'model' => 'BigBrand',
    'table' => 'big_brands',
    'route' => 'big_brands',
    'area' => 'admin',
    'module' => 'M15.14',
    'permission' => 'admin.big_listing',
    'menu' => false,
    'order_by' => ['name_en' => 'asc'],

    'fields' => [
        'name_en' => ['type' => 'text', 'max' => 60, 'required' => true, 'unique' => true, 'searchable' => true],
        'name_bn' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'is_active' => ['type' => 'boolean', 'default' => true, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'গাড়ি ও যন্ত্রের ব্র্যান্ড',
            'singular' => 'ব্র্যান্ড',
            'fields' => ['name_en' => 'নাম (ইংরেজি)', 'name_bn' => 'নাম (বাংলা)', 'is_active' => 'চালু'],
            'help' => ['is_active' => 'টিক তুলে দিলে নতুন করে বাছা যাবে না। আগের বিজ্ঞাপন যেমন ছিল থাকবে।'],
        ],
        'en' => [
            'title' => 'Brands of vehicles and machines',
            'singular' => 'Brand',
            'fields' => ['name_en' => 'Name (English)', 'name_bn' => 'Name (Bangla)', 'is_active' => 'On'],
            'help' => ['is_active' => 'Off: nobody can pick it any more. What is listed already stays as it is.'],
        ],
    ],

    'examples' => [
        ['name_en' => 'Volvo', 'name_bn' => 'ভলভো', 'is_active' => true],
        ['name_en' => 'Sonalika', 'name_bn' => 'সোনালিকা', 'is_active' => true],
    ],
];
