<?php

// M60.02 The farmers who buy on credit: a person of M10 with what he keeps and the usual days after his sale.
// Generated with: php artisan hisab:crud farmer_farms. Changed by hand after that (batch 36; keep when regenerating): the
// person is party_id (unique in the shop, chosen or a new name), Support\Farmers is the only writer, routes are named
// farmer_credits, a page is addressed by the person (/panel/farmer_credits/{party}) and the list shows the ledger's sums.

return [
    'model' => 'FarmerFarm',
    'table' => 'farmer_farms',
    'route' => 'farmer_farms',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M60.02',
    'permission' => 'commerce.feed_shop.credit',
    'menu' => false,
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'keeps' => ['type' => 'select', 'options' => ['poultry', 'dairy', 'cattle', 'fish', 'other'], 'default' => 'poultry', 'required' => true],
        'heads' => ['type' => 'integer', 'min' => 1, 'max' => 9999999],
        'days' => ['type' => 'integer', 'min' => 0, 'max' => 365],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'খামারির বাকি', 'singular' => 'খামারি', 'fields' => ['keeps' => 'কী পালেন', 'heads' => 'কয়টি', 'days' => 'বিক্রির কত দিন পরে টাকা দেন', 'note' => 'নোট'], 'options' => ['keeps' => ['poultry' => 'মুরগি বা হাঁস', 'dairy' => 'দুধের গরু', 'cattle' => 'মোটাতাজার গরু', 'fish' => 'মাছ', 'other' => 'অন্য কিছু']]],
        'en' => ['title' => 'Credit to farmers', 'singular' => 'Farmer', 'fields' => ['keeps' => 'Keeps', 'heads' => 'How many', 'days' => 'Pays so many days after the sale', 'note' => 'Note'], 'options' => ['keeps' => ['poultry' => 'Poultry', 'dairy' => 'Dairy cows', 'cattle' => 'Cattle to fatten', 'fish' => 'Fish', 'other' => 'Something else']]],
    ],

    'examples' => [
        ['keeps' => 'poultry', 'heads' => 1000, 'days' => 7],
        ['keeps' => 'fish', 'heads' => 5000, 'days' => 10],
    ],
];
