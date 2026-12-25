<?php

// M55.01 The flats, rooms and shops of a house.
// Generated with: php artisan hisab:crud rent_units. Changed by hand after that (batch 33; keep when regenerating): the key is the id of the
// asset of M33 (asset_id), Support\Units is the only writer, the state is read from the tenants, and empty ones stand first in the list.

return [
    'model' => 'RentUnit',
    'table' => 'rent_units',
    'route' => 'rent_units',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M55.01',
    'permission' => 'home.rent.unit',
    'menu' => false,
    'order_by' => ['number' => 'asc'],

    'fields' => [
        'number' => ['type' => 'text', 'max' => 20, 'required' => true, 'searchable' => true],
        'kind' => ['type' => 'select', 'options' => ['flat', 'room', 'seat', 'shop', 'office', 'store', 'garage', 'other'], 'required' => true, 'default' => 'flat'],
        'floor' => ['type' => 'integer', 'min' => 0, 'max' => 100],
        'sq_ft' => ['type' => 'integer', 'min' => 1, 'max' => 100000],
        'rooms' => ['type' => 'integer', 'min' => 1, 'max' => 50, 'list' => false],
        'power_meter' => ['type' => 'text', 'max' => 40, 'list' => false],
        'gas_meter' => ['type' => 'text', 'max' => 40, 'list' => false],
        'words' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'ফ্ল্যাট ও ইউনিট', 'singular' => 'ইউনিট',
            'fields' => ['number' => 'নম্বর বা নাম', 'kind' => 'কী ধরনের', 'floor' => 'কত তলায়', 'sq_ft' => 'মাপ (বর্গফুট)', 'rooms' => 'কয়টা রুম', 'power_meter' => 'বিদ্যুৎ মিটারের নম্বর', 'gas_meter' => 'গ্যাস মিটারের নম্বর', 'words' => 'নোট'],
            'options' => ['kind' => ['flat' => 'ফ্ল্যাট', 'room' => 'রুম', 'seat' => 'সিট', 'shop' => 'দোকান', 'office' => 'অফিস', 'store' => 'গুদাম', 'garage' => 'গ্যারেজ', 'other' => 'অন্য কিছু']]],
        'en' => ['title' => 'Flats and units', 'singular' => 'Unit',
            'fields' => ['number' => 'Number or name', 'kind' => 'What it is', 'floor' => 'Floor', 'sq_ft' => 'Size (square feet)', 'rooms' => 'Rooms', 'power_meter' => 'Number of the electricity meter', 'gas_meter' => 'Number of the gas meter', 'words' => 'Note'],
            'options' => ['kind' => ['flat' => 'Flat', 'room' => 'Room', 'seat' => 'Seat', 'shop' => 'Shop', 'office' => 'Office', 'store' => 'Store', 'garage' => 'Garage', 'other' => 'Something else']]],
    ],

    'examples' => [
        ['number' => 'A1', 'kind' => 'flat', 'floor' => 1, 'sq_ft' => 900],
        ['number' => 'দোকান ১', 'kind' => 'shop', 'floor' => 0, 'sq_ft' => 200],
    ],
];
