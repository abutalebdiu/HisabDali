<?php

// M63.03 What is usually wrong with a thing that comes in for repair (the chips on the ticket). Definition for: php artisan hisab:crud
// repair_faults. Changed by hand after that (batch 38): written by Support\Faults (names in use, the change log), out of use instead of
// delete, one form view, the starting list.

return [
    'model' => 'RepairFault',
    'table' => 'repair_faults',
    'route' => 'repair_faults',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M63.03',
    'permission' => 'commerce.phone_shop.repair',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'name_bn' => 'asc'],

    'fields' => [
        'name_bn' => ['type' => 'text', 'max' => 40, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 40, 'searchable' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'required' => true, 'default' => 0, 'list' => false, 'help' => true],
        'active' => ['type' => 'boolean', 'default' => true, 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কী কী সমস্যা আসে',
            'singular' => 'সমস্যা',
            'fields' => ['name_bn' => 'সমস্যার নাম', 'name_en' => 'নাম (ইংরেজি)', 'sort' => 'তালিকায় ক্রম', 'active' => 'চালু'],
            'help' => ['sort' => 'ছোট সংখ্যা আগে আসে।'],
        ],
        'en' => [
            'title' => 'Usual faults',
            'singular' => 'Fault',
            'fields' => ['name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)', 'sort' => 'Order in the list', 'active' => 'In use'],
            'help' => ['sort' => 'Smaller numbers come first.'],
        ],
    ],

    'examples' => [
        ['name_bn' => 'ডিসপ্লে', 'name_en' => 'Display', 'sort' => 1],
        ['name_bn' => 'ব্যাটারি', 'name_en' => 'Battery', 'sort' => 2],
    ],
];
