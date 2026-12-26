<?php

// M64.02 Sites of a customer or contractor: where the goods go and what is owed for that place.
// Generated with: php artisan hisab:crud customer_sites. Changed by hand after that (batch 38; keep when regenerating): the place is
// kept encrypted, whoever receives there is a name in words or a party (never a mobile), Support\Sites is the only writer, there is no
// delete once a sale is for the site (it is closed instead), and what is owed is read from the books by Support\SiteBook.

return [
    'model' => 'CustomerSite',
    'table' => 'customer_sites',
    'route' => 'customer_sites',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M64.02',
    'permission' => 'commerce.hardware.site',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'place' => ['type' => 'text', 'max' => 200, 'list' => false],
        'receiver_name' => ['type' => 'text', 'max' => 80, 'list' => false],
        'limit_paisa' => ['type' => 'money'],
        'state' => ['type' => 'select', 'options' => ['open', 'closed'], 'required' => true, 'default' => 'open', 'filter' => true],
        'note' => ['type' => 'text', 'max' => 200, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'গ্রাহকের সাইট', 'singular' => 'সাইট', 'fields' => ['name' => 'সাইটের নাম', 'place' => 'কোথায়', 'receiver_name' => 'সাইটে কে মাল নেন', 'limit_paisa' => 'এই সাইটে সর্বোচ্চ বাকি', 'state' => 'অবস্থা', 'note' => 'নোট'], 'options' => ['state' => ['open' => 'চালু', 'closed' => 'বন্ধ']]],
        'en' => ['title' => 'Sites of customers', 'singular' => 'Site', 'fields' => ['name' => 'Name of the site', 'place' => 'Where it is', 'receiver_name' => 'Who receives the goods there', 'limit_paisa' => 'Most that may be owed for this site', 'state' => 'State', 'note' => 'Note'], 'options' => ['state' => ['open' => 'Open', 'closed' => 'Closed']]],
    ],

    'examples' => [['name' => 'নমুনা বাড়ি, ৬ তলা', 'state' => 'open'], ['name' => 'নমুনা মার্কেট', 'state' => 'open']],
];
