<?php

// M57.06 The feed dealers of a poultry farm: a person of M10 with the terms between the two.
// Generated with: php artisan hisab:crud feed_dealers. Changed by hand after that (batch 35; keep when regenerating): the
// person is party_id (unique in the business, chosen or a new name), Support\Dealers is the only writer, the list and the page
// of a dealer show the sums out of the ledger, and pages are addressed by the person (/panel/feed_dealers/{party}).

return [
    'model' => 'FeedDealer',
    'table' => 'feed_dealers',
    'route' => 'feed_dealers',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M57.06',
    'permission' => 'agri.livestock.dealer',
    'menu' => false,
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'terms' => ['type' => 'longtext', 'max' => 500, 'list' => false, 'searchable' => true],
        'takes_birds' => ['type' => 'boolean', 'default' => false],
        'credit_limit' => ['type' => 'money', 'list' => false],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'ফিড ডিলার', 'singular' => 'ডিলার', 'fields' => ['terms' => 'কী কথা হয়েছে', 'takes_birds' => 'মুরগি তিনি নেন', 'credit_limit' => 'কত টাকা পর্যন্ত বাকি দেবেন', 'note' => 'নোট']],
        'en' => ['title' => 'Feed dealers', 'singular' => 'Dealer', 'fields' => ['terms' => 'What was agreed', 'takes_birds' => 'Takes the birds', 'credit_limit' => 'Credit up to', 'note' => 'Note']],
    ],

    'examples' => [
        ['terms' => 'ব্যাচ বিক্রির পর হিসাব', 'takes_birds' => true, 'credit_limit' => 200000],
        ['terms' => 'মাসে মাসে টাকা', 'takes_birds' => false, 'credit_limit' => 50000],
    ],
];
