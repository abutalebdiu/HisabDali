<?php

// M85.04 The arotdars a fish farm sells through: a person of M10 with the name of the arot and the usual commission.
// Generated with: php artisan hisab:crud fish_arots. Changed by hand after that (batch 47; keep when regenerating): the
// person is party_id (unique in the business, chosen or a new name), Support\Arots is the only writer, the list and the page
// of an arotdar show the sums out of the ledger, and pages are addressed by the person (/panel/fish_arots/{party}).

return [
    'model' => 'FishArot',
    'table' => 'fish_arots',
    'route' => 'fish_arots',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M85.04',
    'permission' => 'agri.fishery.arot',
    'menu' => false,
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'arot_name' => ['type' => 'text', 'max' => 100, 'searchable' => true],
        'market' => ['type' => 'text', 'max' => 100, 'searchable' => true],
        'commission_pct' => ['type' => 'percent'],
        'terms' => ['type' => 'longtext', 'max' => 500, 'list' => false],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'আড়তদার', 'singular' => 'আড়তদার', 'fields' => ['arot_name' => 'আড়তের নাম', 'market' => 'বাজার', 'commission_pct' => 'সাধারণত কত % কমিশন নেন', 'terms' => 'কী কথা হয়েছে', 'note' => 'নোট']],
        'en' => ['title' => 'Arotdars', 'singular' => 'Arotdar', 'fields' => ['arot_name' => 'Name of the arot', 'market' => 'Market', 'commission_pct' => 'Usual commission in %', 'terms' => 'What was agreed', 'note' => 'Note']],
    ],

    'examples' => [
        ['arot_name' => 'মায়ের দোয়া মৎস্য আড়ত', 'market' => 'বড় বাজার', 'terms' => 'মাছ তাঁর আড়তেই দেব'],
        ['arot_name' => 'ভাই ভাই ফিশ', 'market' => 'ঘাট বাজার', 'terms' => 'সপ্তাহে হিসাব'],
    ],
];
