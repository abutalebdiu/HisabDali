<?php

// M43.02 Clothes a laundry takes in. Definition for: php artisan hisab:crud laundry_garments. Changed by hand after that:
// written by Support\Catalog (names in use, the change log), out of use instead of delete, one form view, the sample list.

return [
    'model' => 'LaundryGarment',
    'table' => 'laundry_garments',
    'route' => 'laundry_garments',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M43.02',
    'permission' => 'service.laundry.price',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'name_bn' => 'asc'],

    'fields' => [
        'name_bn' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 100, 'searchable' => true],
        'pieces' => ['type' => 'integer', 'min' => 1, 'max' => 20, 'required' => true, 'default' => 1, 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'required' => true, 'default' => 0, 'list' => false, 'help' => true],
        'active' => ['type' => 'boolean', 'default' => true, 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কাপড়ের তালিকা',
            'singular' => 'কাপড়',
            'fields' => ['name_bn' => 'কাপড়ের নাম', 'name_en' => 'নাম (ইংরেজি)', 'pieces' => 'একটায় কয় টুকরা', 'sort' => 'তালিকায় ক্রম', 'active' => 'চালু'],
            'help' => ['pieces' => 'যেমন স্যুটে ২ টুকরা: কোট ও প্যান্ট। প্রতি টুকরায় আলাদা ট্যাগ হয়।', 'sort' => 'ছোট সংখ্যা আগে আসে।'],
        ],
        'en' => [
            'title' => 'Clothes',
            'singular' => 'Garment',
            'fields' => ['name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)', 'pieces' => 'Pieces in one', 'sort' => 'Order in the list', 'active' => 'In use'],
            'help' => ['pieces' => 'A suit has 2 pieces: coat and trousers. Each piece gets its own tag.', 'sort' => 'Smaller numbers come first.'],
        ],
    ],

    'examples' => [
        ['name_bn' => 'শার্ট', 'name_en' => 'Shirt', 'pieces' => 1, 'sort' => 1],
        ['name_bn' => 'স্যুট', 'name_en' => 'Suit', 'pieces' => 2, 'sort' => 2],
    ],
];
