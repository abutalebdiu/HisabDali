<?php

// M21.02 Fairs of the whole shop (Eid, Pahela Baishakh): the admin sets the
// days and the least percent off, sellers join with their own offers, and
// buyers see them together at /shop/offers.
// Generated with: php artisan hisab:crud shop_campaigns. Hand-added after
// generating (keep when regenerating): the last day not before the first,
// audit, "running now" and the number of offers on the list, and no delete
// while a seller joined.

return [
    'model' => 'ShopCampaign',
    'table' => 'shop_campaigns',
    'route' => 'shop_campaigns',
    'area' => 'admin',
    'module' => 'M21.02',
    'permission' => 'admin.promotion',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'title_bn' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true],
        'title_en' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true, 'list' => false],
        'text_bn' => ['type' => 'text', 'max' => 160, 'list' => false],
        'text_en' => ['type' => 'text', 'max' => 160, 'list' => false],
        'starts_on' => ['type' => 'plan_date', 'required' => true],
        'ends_on' => ['type' => 'plan_date', 'required' => true, 'help' => true],
        'min_percent' => ['type' => 'integer', 'min' => 1, 'max' => 90, 'required' => true, 'default' => 5, 'help' => true],
        'is_active' => ['type' => 'boolean', 'default' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'মেলা',
            'singular' => 'মেলা',
            'fields' => [
                'title_bn' => 'নাম (বাংলা)', 'title_en' => 'নাম (ইংরেজি)', 'text_bn' => 'ছোট লেখা (বাংলা)', 'text_en' => 'ছোট লেখা (ইংরেজি)',
                'starts_on' => 'কবে থেকে', 'ends_on' => 'কবে পর্যন্ত', 'min_percent' => 'কমপক্ষে কত শতাংশ ছাড়', 'is_active' => 'চালু',
            ],
            'help' => [
                'ends_on' => 'এই দিনটাতেও চলবে।',
                'min_percent' => 'এর কম ছাড়ের অফার মেলায় যোগ দিতে পারবে না।',
            ],
        ],
        'en' => [
            'title' => 'Fairs',
            'singular' => 'Fair',
            'fields' => [
                'title_bn' => 'Name (Bangla)', 'title_en' => 'Name (English)', 'text_bn' => 'Short text (Bangla)', 'text_en' => 'Short text (English)',
                'starts_on' => 'From', 'ends_on' => 'Until', 'min_percent' => 'Least percent off', 'is_active' => 'On',
            ],
            'help' => [
                'ends_on' => 'It runs on this day too.',
                'min_percent' => 'An offer with less off cannot join the fair.',
            ],
        ],
    ],

    // Two valid records for the generated test.
    'examples' => [
        ['title_bn' => 'ঈদ মেলা', 'title_en' => 'Eid fair', 'text_bn' => 'সব দোকানে ছাড়', 'text_en' => 'Less in every shop', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'min_percent' => 10, 'is_active' => true],
        ['title_bn' => 'বৈশাখী মেলা', 'title_en' => 'Baishakhi fair', 'starts_on' => '2027-04-10', 'ends_on' => '2027-04-16', 'min_percent' => 5, 'is_active' => false],
    ],
];
