<?php

// M15.14 Kinds of vehicles and big machines (truck, pickup, car, tractor …):
// the seller picks one, buyers filter by it. "papers" says whether the form
// asks for registration, fitness and tax token (a pedal rickshaw has none).
// Generated with: php artisan hisab:crud big_kinds. Hand-added after
// generating (keep when regenerating): the tabs of the pages of big things,
// the keys of this page (admin.big_listing.view and .update), audit.

return [
    'model' => 'BigKind',
    'table' => 'big_kinds',
    'route' => 'big_kinds',
    'area' => 'admin',
    'module' => 'M15.14',
    'permission' => 'admin.big_listing',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'name_bn' => 'asc'],

    'fields' => [
        'key' => ['type' => 'code', 'max' => 30, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'name_bn' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'icon' => ['type' => 'text', 'max' => 16, 'help' => true, 'list' => false],
        'has_papers' => ['type' => 'boolean', 'default' => true, 'help' => true],
        'is_active' => ['type' => 'boolean', 'default' => true, 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'required' => true, 'default' => 100, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'গাড়ি ও যন্ত্রের ধরন',
            'singular' => 'ধরন',
            'fields' => ['key' => 'কোড', 'name_bn' => 'নাম (বাংলা)', 'name_en' => 'নাম (ইংরেজি)', 'icon' => 'ছোট ছবি (ইমোজি)', 'has_papers' => 'গাড়ির কাগজ লাগে', 'is_active' => 'চালু', 'sort' => 'ক্রম'],
            'help' => [
                'key' => 'ছোট ইংরেজি অক্ষর, যেমন truck। পরে বদলানো যায় না।',
                'icon' => 'ছবি না থাকলে এটা দেখায়। একটা ইমোজি দিন, যেমন 🚚।',
                'has_papers' => 'টিক দিলে নিবন্ধন, ফিটনেস আর ট্যাক্স টোকেনের কথা জানতে চাওয়া হয়।',
                'is_active' => 'টিক তুলে দিলে নতুন করে বাছা যাবে না। আগের বিজ্ঞাপন যেমন ছিল থাকবে।',
            ],
        ],
        'en' => [
            'title' => 'Kinds of vehicles and machines',
            'singular' => 'Kind',
            'fields' => ['key' => 'Code', 'name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)', 'icon' => 'Small picture (emoji)', 'has_papers' => 'Has vehicle papers', 'is_active' => 'On', 'sort' => 'Order'],
            'help' => [
                'key' => 'Small English letters, for example truck. It cannot be changed later.',
                'icon' => 'Shown when there is no photo. One emoji, for example 🚚.',
                'has_papers' => 'Ticked: the form asks about registration, fitness and tax token.',
                'is_active' => 'Off: nobody can pick it any more. What is listed already stays as it is.',
            ],
        ],
    ],

    'examples' => [
        ['key' => 'crane', 'name_bn' => 'ক্রেন', 'name_en' => 'Crane', 'icon' => '🏗️', 'has_papers' => true, 'is_active' => true, 'sort' => 210],
        ['key' => 'boat', 'name_bn' => 'নৌকা', 'name_en' => 'Boat', 'icon' => '⛵', 'has_papers' => false, 'is_active' => true, 'sort' => 220],
    ],
];
