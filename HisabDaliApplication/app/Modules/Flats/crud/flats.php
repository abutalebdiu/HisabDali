<?php

// M50.01 The flats of a building.
// Generated with: php artisan hisab:crud flats. Changed by hand after that (batch 31; keep when regenerating): the key is the id of the asset
// of M33 (asset_id, no id of its own), Support\Flats is the only writer, and block, floor, people and charge are shown together in the list.

return [
    'model' => 'Flat',
    'table' => 'flats',
    'route' => 'flats',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M50.01',
    'permission' => 'community.building.flat',
    'menu' => false,
    'order_by' => ['number' => 'asc'],

    'fields' => [
        'number' => ['type' => 'text', 'max' => 20, 'required' => true, 'searchable' => true],
        'block' => ['type' => 'text', 'max' => 40, 'searchable' => true],
        'floor' => ['type' => 'integer', 'min' => 0, 'max' => 100],
        'sq_ft' => ['type' => 'integer', 'min' => 1, 'max' => 100000],
        'parking' => ['type' => 'text', 'max' => 60, 'list' => false],
        'state' => ['type' => 'select', 'options' => ['owner', 'let', 'empty'], 'required' => true, 'default' => 'owner'],
        'payer' => ['type' => 'select', 'options' => ['owner', 'tenant'], 'required' => true, 'default' => 'owner', 'list' => false],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'ফ্ল্যাট', 'singular' => 'ফ্ল্যাট',
            'fields' => ['number' => 'ফ্ল্যাট নম্বর', 'block' => 'ভবন বা ব্লক', 'floor' => 'কত তলা', 'sq_ft' => 'মাপ (বর্গফুট)', 'parking' => 'পার্কিং', 'state' => 'এখন কে থাকেন', 'payer' => 'সার্ভিস চার্জ কে দেন', 'note' => 'নোট'],
            'options' => ['state' => ['owner' => 'মালিক নিজে থাকেন', 'let' => 'ভাড়া দেওয়া', 'empty' => 'খালি'], 'payer' => ['owner' => 'মালিক', 'tenant' => 'ভাড়াটিয়া']]],
        'en' => ['title' => 'Flats', 'singular' => 'Flat',
            'fields' => ['number' => 'Flat number', 'block' => 'Building or block', 'floor' => 'Floor', 'sq_ft' => 'Size (square feet)', 'parking' => 'Parking', 'state' => 'Who lives there now', 'payer' => 'Who pays the service charge', 'note' => 'Note'],
            'options' => ['state' => ['owner' => 'The owner lives there', 'let' => 'Let out', 'empty' => 'Empty'], 'payer' => ['owner' => 'Owner', 'tenant' => 'Tenant']]],
    ],

    'examples' => [
        ['number' => 'A-1', 'floor' => 1, 'sq_ft' => 1250, 'state' => 'owner', 'payer' => 'owner'],
        ['number' => 'A-2', 'floor' => 1, 'sq_ft' => 1100, 'state' => 'let', 'payer' => 'tenant'],
    ],
];
