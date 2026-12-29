<?php

// M68.05 Things lent for rent. Definition for: php artisan hisab:crud gear_hires.
// Changed by hand after that (batch 41; keep when regenerating): only the list and the plain fields started here. Lending is a process: written by Support\Hires under a
// lock of the things, with an operation of the same id, copied prices, and money that is read from the vouchers (Support\HireMoney).

return [
    'model' => 'GearHire',
    'table' => 'gear_hires',
    'route' => 'gear_hires',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M68.05',
    'permission' => 'service.events.hire',
    'menu' => false,
    'order_by' => ['out_on' => 'asc'],

    'fields' => [
        'out_on' => ['type' => 'date', 'required' => true, 'list' => true],
        'back_on' => ['type' => 'date', 'required' => true, 'list' => true],
        'days' => ['type' => 'integer', 'min' => 1, 'max' => 400],
        'carry_words' => ['type' => 'text', 'max' => 120, 'searchable' => true, 'list' => false],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'জিনিস ভাড়ায় দেওয়া', 'singular' => 'ভাড়া', 'fields' => ['out_on' => 'কবে যাবে', 'back_on' => 'কবে ফেরত আসবে', 'days' => 'কত দিনের ভাড়া', 'carry_words' => 'গাড়ি ভাড়া বা বহন', 'note' => 'নোট']],
        'en' => ['title' => 'Things lent for rent', 'singular' => 'Hire', 'fields' => ['out_on' => 'Goes out on', 'back_on' => 'Comes back on', 'days' => 'Days of rent', 'carry_words' => 'Carrying', 'note' => 'Note']],
    ],

    'examples' => [
        ['out_on' => '2027-02-11', 'back_on' => '2027-02-13', 'days' => 2, 'carry_words' => 'ভ্যানে আনা-নেওয়া', 'note' => null],
        ['out_on' => '2027-02-14', 'back_on' => '2027-02-15', 'days' => 1, 'carry_words' => null, 'note' => null],
    ],
];
