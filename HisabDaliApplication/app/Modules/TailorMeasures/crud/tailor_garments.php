<?php

// M62.02 Kinds of clothes a tailor sews. Definition for: php artisan hisab:crud tailor_garments. Changed by hand after that (batch 37):
// written by Support\Garments (names in use, the change log), the places to measure (column fields), out of use instead of delete, one
// form view, the starting list.

return [
    'model' => 'TailorGarment',
    'table' => 'tailor_garments',
    'route' => 'tailor_garments',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M62.02',
    'permission' => 'commerce.tailoring.order',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'name_bn' => 'asc'],

    'fields' => [
        'name_bn' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 60, 'searchable' => true],
        'wage' => ['type' => 'money', 'list' => true],
        'days' => ['type' => 'integer', 'min' => 0, 'max' => 60, 'required' => true, 'default' => 7, 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'required' => true, 'default' => 0, 'list' => false, 'help' => true],
        'active' => ['type' => 'boolean', 'default' => true, 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কী কী সেলাই করেন',
            'singular' => 'পোশাক',
            'fields' => ['name_bn' => 'পোশাকের নাম', 'name_en' => 'নাম (ইংরেজি)', 'wage' => 'সেলাইয়ের মজুরি (একটা)', 'days' => 'সাধারণত কত দিন লাগে', 'sort' => 'তালিকায় ক্রম', 'active' => 'চালু'],
            'help' => ['days' => 'এটা ধরে ডেলিভারির তারিখ বলে দেওয়া হয়।', 'sort' => 'ছোট সংখ্যা আগে আসে।'],
        ],
        'en' => [
            'title' => 'What you sew',
            'singular' => 'Garment',
            'fields' => ['name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)', 'wage' => 'Sewing charge (one)', 'days' => 'Days it usually takes', 'sort' => 'Order in the list', 'active' => 'In use'],
            'help' => ['days' => 'The delivery day is proposed from it.', 'sort' => 'Smaller numbers come first.'],
        ],
    ],

    'examples' => [
        ['name_bn' => 'পাঞ্জাবি', 'name_en' => 'Panjabi', 'wage' => 0, 'days' => 7, 'sort' => 1],
        ['name_bn' => 'শার্ট', 'name_en' => 'Shirt', 'wage' => 0, 'days' => 5, 'sort' => 2],
    ],
];
