<?php

// M59.04 Advances of buyers: who booked which animal, at what price, and when they take it.
// Generated with: php artisan hisab:crud buyer_advances. Changed by hand after that (batch 36; keep when regenerating): the buyer
// is party_id and the animal livestock_unit_id, the money is a collection (BuyerAdvances\Support\Advances is the only writer),
// what is left is read from the vouchers, and there is no delete: a booking is used or called off.

return [
    'model' => 'BuyerAdvance',
    'table' => 'buyer_advances',
    'route' => 'buyer_advances',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M59.04',
    'permission' => 'agri.livestock.money',
    'menu' => false,
    'order_by' => ['take_on' => 'asc'],

    'fields' => [
        'agreed' => ['type' => 'money'],
        'take_on' => ['type' => 'plan_date'],
        'state' => ['type' => 'select', 'options' => ['open', 'used', 'called_off'], 'default' => 'open', 'required' => true],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'ক্রেতার অগ্রিম', 'singular' => 'বায়না', 'fields' => ['agreed' => 'ঠিক হওয়া দাম', 'take_on' => 'কবে নেবেন', 'state' => 'অবস্থা', 'note' => 'নোট'], 'options' => ['state' => ['open' => 'আছে', 'used' => 'বিক্রি হয়েছে', 'called_off' => 'বাতিল']]],
        'en' => ['title' => 'Advances of buyers', 'singular' => 'Booking', 'fields' => ['agreed' => 'Price agreed', 'take_on' => 'Taken on', 'state' => 'State', 'note' => 'Note'], 'options' => ['state' => ['open' => 'Standing', 'used' => 'Sold', 'called_off' => 'Called off']]],
    ],

    'examples' => [
        ['agreed' => 120000, 'take_on' => '2027-05-10', 'state' => 'open'],
        ['agreed' => 95000, 'take_on' => '2027-05-12', 'state' => 'open'],
    ],
];
