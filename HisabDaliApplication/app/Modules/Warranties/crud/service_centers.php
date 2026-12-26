<?php

// M63.02 Service centres of companies: public places the shop writes down itself, empty at the start. Generated with: php artisan hisab:crud
// service_centers. Changed by hand after that (batch 38; keep when regenerating): the folder is Warranties, the keys of the warranties, no page
// of its own for one centre, a centre that is used is not deleted.

return [
    'model' => 'ServiceCenter',
    'table' => 'service_centers',
    'route' => 'service_centers',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M63.02',
    'permission' => 'commerce.phone_shop.warranty',
    'menu' => false,
    'order_by' => ['brand' => 'asc'],

    'fields' => [
        'brand' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'name' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true],
        'place' => ['type' => 'text', 'max' => 200, 'searchable' => true],
        'phone' => ['type' => 'text', 'max' => 60],
        'hours' => ['type' => 'text', 'max' => 120],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'সার্ভিস সেন্টার', 'singular' => 'সার্ভিস সেন্টার', 'fields' => ['brand' => 'ব্র্যান্ড', 'name' => 'নাম', 'place' => 'ঠিকানা', 'phone' => 'ফোন', 'hours' => 'কখন খোলা', 'note' => 'নোট']],
        'en' => ['title' => 'Service centres', 'singular' => 'Service centre', 'fields' => ['brand' => 'Brand', 'name' => 'Name', 'place' => 'Address', 'phone' => 'Phone', 'hours' => 'Open hours', 'note' => 'Note']],
    ],

    'examples' => [
        ['brand' => 'নমুনা', 'name' => 'নমুনা সার্ভিস সেন্টার', 'place' => 'নমুনা রোড', 'hours' => 'সকাল ১০টা থেকে বিকাল ৫টা'],
        ['brand' => 'নমুনা দুই', 'name' => 'দ্বিতীয় সার্ভিস সেন্টার', 'place' => 'নমুনা বাজার', 'phone' => '02-0000000'],
    ],
];
