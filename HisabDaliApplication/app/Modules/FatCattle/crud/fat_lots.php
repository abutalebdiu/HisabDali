<?php

// M59.01 Lots of animals that are fattened together, such as "কোরবানি ২০২৭".
// Generated with: php artisan hisab:crud fat_lots. Changed by hand after that (batch 36; keep when regenerating): the module folder is
// FatCattle, a lot shows how many animals it has, and it is taken away only while no animal stands in it. The animals themselves
// (livestock_units with a row of fat_animals), buying and the pages of an animal are written by hand.

return [
    'model' => 'FatLot',
    'table' => 'fat_lots',
    'route' => 'fat_lots',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M59.01',
    'permission' => 'agri.livestock.unit',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'name' => ['type' => 'text', 'required' => true, 'max' => 100, 'searchable' => true],
        'starts_on' => ['type' => 'date', 'required' => true],
        'sell_on' => ['type' => 'date'],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'গরুর ব্যাচ', 'singular' => 'ব্যাচ', 'fields' => ['name' => 'ব্যাচের নাম', 'starts_on' => 'কবে শুরু', 'sell_on' => 'কবে বেচতে চান', 'note' => 'নোট']],
        'en' => ['title' => 'Lots of cattle', 'singular' => 'Lot', 'fields' => ['name' => 'Name of the lot', 'starts_on' => 'Starts on', 'sell_on' => 'Means to sell on', 'note' => 'Note']],
    ],

    'examples' => [
        ['name' => 'কোরবানি ২০২৭', 'starts_on' => '2026-12-01', 'sell_on' => '2027-05-10'],
        ['name' => 'শীতের ব্যাচ', 'starts_on' => '2026-11-01'],
    ],
];
