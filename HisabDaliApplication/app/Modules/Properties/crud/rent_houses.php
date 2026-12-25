<?php

// M55.01 The houses of a landlord.
// Generated with: php artisan hisab:crud rent_houses. Changed by hand after that (batch 33; keep when regenerating): the key is the id of the
// asset of M33 (asset_id, no id of its own), Support\Houses is the only writer, and the list shows let, empty and own units of each house.

return [
    'model' => 'RentHouse',
    'table' => 'rent_houses',
    'route' => 'rent_houses',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M55.01',
    'permission' => 'home.rent.unit',
    'menu' => false,
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'kind' => ['type' => 'select', 'options' => ['house', 'building', 'market', 'tinshed', 'store', 'other'], 'required' => true, 'default' => 'house'],
        'district' => ['type' => 'text', 'max' => 40],
        'upazila' => ['type' => 'text', 'max' => 80],
        'address' => ['type' => 'text', 'max' => 200, 'list' => false],
        'floors' => ['type' => 'integer', 'min' => 1, 'max' => 100, 'list' => false],
        'words' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'বাড়ি', 'singular' => 'বাড়ি',
            'fields' => ['name' => 'বাড়ির নাম', 'kind' => 'কী ধরনের', 'district' => 'জেলা', 'upazila' => 'উপজেলা বা থানা', 'address' => 'ঠিকানা', 'floors' => 'কত তলা', 'words' => 'নোট'],
            'options' => ['kind' => ['house' => 'বাড়ি', 'building' => 'ভবন', 'market' => 'মার্কেট', 'tinshed' => 'টিনশেড', 'store' => 'গ্যারেজ বা গুদাম', 'other' => 'অন্য কিছু']]],
        'en' => ['title' => 'Houses', 'singular' => 'House',
            'fields' => ['name' => 'Name of the house', 'kind' => 'What it is', 'district' => 'District', 'upazila' => 'Upazila or thana', 'address' => 'Address', 'floors' => 'Floors', 'words' => 'Note'],
            'options' => ['kind' => ['house' => 'House', 'building' => 'Building', 'market' => 'Market', 'tinshed' => 'Tin shed', 'store' => 'Garage or store', 'other' => 'Something else']]],
    ],

    'examples' => [
        ['name' => 'শাপলা ভবন', 'kind' => 'building', 'floors' => 3],
        ['name' => 'নদীর পাড়ের বাড়ি', 'kind' => 'house', 'floors' => 1],
    ],
];
