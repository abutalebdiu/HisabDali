<?php

// M55.01 The tenants of a landlord: a person of M10 in a unit from a day to a day.
// Generated with: php artisan hisab:crud rent_tenants. Changed by hand after that (batch 33; keep when regenerating): the table is
// rent_tenancies, Support\Tenancies is the only writer, the words are encrypted, and the papers (NID, pictures) have a page of their own.

return [
    'model' => 'RentTenancy',
    'table' => 'rent_tenancies',
    'route' => 'rent_tenants',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M55.01',
    'permission' => 'home.rent.tenant',
    'menu' => false,
    'order_by' => ['from_on' => 'desc'],

    'fields' => [
        'from_on' => ['type' => 'date', 'required' => true],
        'people' => ['type' => 'integer', 'min' => 1, 'max' => 100],
        'words' => ['type' => 'longtext', 'max' => 500, 'list' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'ভাড়াটিয়া', 'singular' => 'ভাড়াটিয়া', 'fields' => ['from_on' => 'কবে থেকে', 'people' => 'কতজন থাকেন', 'words' => 'নোট']],
        'en' => ['title' => 'Tenants', 'singular' => 'Tenant', 'fields' => ['from_on' => 'Since', 'people' => 'How many people live there', 'words' => 'Note']],
    ],

    'examples' => [
        ['from_on' => '2026-01-01', 'people' => 4],
        ['from_on' => '2026-06-01', 'people' => 2],
    ],
];
