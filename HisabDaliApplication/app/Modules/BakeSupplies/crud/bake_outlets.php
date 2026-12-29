<?php

// M67.04 Shops and own outlets a bakery supplies. Generated with: php artisan hisab:crud bake_outlets. Changed by hand after that (batch 40; keep when
// regenerating): a shop hangs on a customer (party_id, unique) whose credit_days are its days to pay, an own outlet on a store of the business
// (stock_location_id, unique, never the main one); Support\Outlets is the only writer of outlets and their prices; one with entries is closed, not deleted;
// what it owes is read from the books.

return [
    'model' => 'BakeOutlet',
    'table' => 'bake_outlets',
    'route' => 'bake_outlets',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M67.04',
    'permission' => 'commerce.bakery.supply',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['shop', 'own'], 'required' => true, 'default' => 'shop', 'filter' => true],
        'sort' => ['type' => 'integer', 'default' => 0],
        'state' => ['type' => 'select', 'options' => ['open', 'closed'], 'required' => true, 'default' => 'open', 'filter' => true],
        'note' => ['type' => 'text', 'max' => 200, 'list' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'আউটলেট', 'singular' => 'আউটলেট', 'fields' => ['kind' => 'কার দোকান', 'sort' => 'যাওয়ার ক্রম', 'state' => 'অবস্থা', 'note' => 'নোট'],
            'options' => ['kind' => ['shop' => 'অন্যের দোকান (বাকিতে নেয়)', 'own' => 'নিজের আউটলেট'], 'state' => ['open' => 'চালু', 'closed' => 'বন্ধ']]],
        'en' => ['title' => 'Outlets', 'singular' => 'Outlet', 'fields' => ['kind' => 'Whose shop', 'sort' => 'Place on the round', 'state' => 'State', 'note' => 'Note'],
            'options' => ['kind' => ['shop' => 'Shop of somebody else (takes on credit)', 'own' => 'Own outlet'], 'state' => ['open' => 'Open', 'closed' => 'Closed']]],
    ],

    'examples' => [['kind' => 'shop', 'sort' => 1, 'state' => 'open'], ['kind' => 'own', 'sort' => 2, 'state' => 'open']],
];
