<?php

// M63.04 Used phones of a shop: each is an ordinary item of M09 with quantity 1, and this row beside it.
// Generated with: php artisan hisab:crud used_phones. Changed by hand after that (batch 38; keep when regenerating): the item is made by
// Items\Support\ItemBook and bought by an ordinary purchase, Support\UsedBook is the only writer, a new one is bought (not just added),
// sold or in the shop is read from the vouchers, and there is no delete: the buying is taken back.

return [
    'model' => 'UsedPhone',
    'table' => 'used_phones',
    'route' => 'used_phones',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M63.04',
    'permission' => 'commerce.phone_shop.used',
    'menu' => false,
    'order_by' => ['bought_on' => 'desc'],

    'fields' => [
        'brand' => ['type' => 'text', 'max' => 40, 'searchable' => true],
        'model' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'memory' => ['type' => 'text', 'max' => 30, 'list' => false],
        'colour' => ['type' => 'text', 'max' => 30, 'list' => false],
        'battery' => ['type' => 'text', 'max' => 60, 'list' => false],
        'condition' => ['type' => 'text', 'max' => 200, 'list' => false],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
        'bought_on' => ['type' => 'date', 'required' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'পুরোনো ফোন', 'singular' => 'পুরোনো ফোন', 'fields' => ['brand' => 'ব্র্যান্ড', 'model' => 'মডেল', 'memory' => 'মেমোরি', 'colour' => 'রং', 'battery' => 'ব্যাটারি', 'condition' => 'কেমন আছে', 'note' => 'নোট', 'bought_on' => 'কেনার দিন']],
        'en' => ['title' => 'Used phones', 'singular' => 'Used phone', 'fields' => ['brand' => 'Brand', 'model' => 'Model', 'memory' => 'Memory', 'colour' => 'Colour', 'battery' => 'Battery', 'condition' => 'Condition', 'note' => 'Note', 'bought_on' => 'Bought on']],
    ],

    'examples' => [
        ['brand' => 'নমুনা', 'model' => 'A54', 'bought_on' => '2026-12-20'],
        ['brand' => 'নমুনা', 'model' => 'Note 12', 'bought_on' => '2026-12-22'],
    ],
];
