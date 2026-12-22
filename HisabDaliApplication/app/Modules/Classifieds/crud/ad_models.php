<?php

// M80.01 Models of a brand. "specs" holds what is known of a model for the
// fields of its category (RAM, engine size …); picking the model fills in
// what the poster left empty.
// Generated with: php artisan hisab:crud ad_models. Hand-added after
// generating (keep when regenerating): the tabs, the brand filter, the specs
// (inputs of the category's own fields), the name is unique in its brand,
// one in use is switched off and not deleted, audit.

return [
    'model' => 'AdModel',
    'table' => 'ad_models',
    'route' => 'ad_models',
    'area' => 'admin',
    'module' => 'M80.01',
    'permission' => 'admin.ad_setup',
    'menu' => false,
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'ad_brand_id' => ['type' => 'relation', 'model' => 'AdBrand', 'table' => 'ad_brands', 'required' => true, 'editable' => false],
        'name' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'is_active' => ['type' => 'boolean', 'default' => true, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বিজ্ঞাপনের মডেল',
            'singular' => 'মডেল',
            'fields' => ['ad_brand_id' => 'ব্র্যান্ড', 'name' => 'মডেলের নাম', 'is_active' => 'চালু'],
            'help' => ['is_active' => 'টিক তুলে দিলে নতুন করে বাছা যাবে না। আগের বিজ্ঞাপন যেমন ছিল থাকবে।'],
        ],
        'en' => [
            'title' => 'Models for ads',
            'singular' => 'Model',
            'fields' => ['ad_brand_id' => 'Brand', 'name' => 'Name of the model', 'is_active' => 'On'],
            'help' => ['is_active' => 'Off: nobody can pick it any more. Ads already posted stay as they are.'],
        ],
    ],

    'examples' => [
        ['name' => 'Zyx 100', 'is_active' => true],
        ['name' => 'Zyx 200', 'is_active' => true],
    ],
];
