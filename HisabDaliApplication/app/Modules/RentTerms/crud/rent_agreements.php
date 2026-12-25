<?php

// M55.02 The agreement of a landlord with a tenant: from a day to a day (or without an end), rent, advance, rises.
// Generated with: php artisan hisab:crud rent_agreements. Changed by hand after that (batch 34; keep when regenerating): the sums and words are
// one encrypted column (data_enc, content()), Support\Agreements is the only writer, renewing, raising the rent and ending are steps of their own.

return [
    'model' => 'RentAgreement',
    'table' => 'rent_agreements',
    'route' => 'rent_agreements',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M55.02',
    'permission' => 'home.rent.agreement',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'starts_on' => ['type' => 'date', 'required' => true],
        'ends_on' => ['type' => 'date'],
        'words' => ['type' => 'longtext', 'max' => 1000, 'list' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'ভাড়ার চুক্তি', 'singular' => 'চুক্তি', 'fields' => ['starts_on' => 'কবে থেকে', 'ends_on' => 'কবে পর্যন্ত', 'words' => 'অন্য শর্ত']],
        'en' => ['title' => 'Rent agreements', 'singular' => 'Agreement', 'fields' => ['starts_on' => 'From', 'ends_on' => 'Until', 'words' => 'Other terms']],
    ],

    'examples' => [
        ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31'],
        ['starts_on' => '2026-06-01'],
    ],
];
