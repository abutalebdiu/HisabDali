<?php

// M50.06 The gate and visitor book of a building (gate_visits). Pages /panel/gate_book.
// Generated with: php artisan hisab:crud gate_book. Changed by hand after that (batch 51; keep when regenerating): name, mobile and reason stand encrypted (*_enc, no
// search in SQL), Support\Visits is the only writer, the form stands above the list of who is inside, a line is emptied and not deleted, and nothing opens before
// somebody with community.building.gate.setting has switched the book on (Support\GateBook). Only with module M50.

return [
    'model' => 'GateVisit',
    'table' => 'gate_visits',
    'route' => 'gate_book',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M50.06',
    'permission' => 'community.building.visit',
    'menu' => false,
    'order_by' => ['in_at' => 'desc'],

    'fields' => [
        // The flat (asset_id) is added by hand: a picker of the flats in use, empty = the office of the association.
        'kind' => ['type' => 'select', 'options' => ['guest', 'delivery', 'worker', 'other'], 'required' => true, 'default' => 'guest'],
        // Encrypted by hand afterwards, so no search: the generator only starts with one.
        'name' => ['type' => 'text', 'min' => 2, 'max' => 100, 'required' => true, 'searchable' => true, 'help' => true],
        'mobile' => ['type' => 'mobile', 'list' => false, 'help' => true],
        'people' => ['type' => 'integer', 'min' => 1, 'max' => 50, 'required' => true, 'default' => 1],
    ],

    'labels' => [
        'bn' => [
            'title' => 'গেটের খাতা', 'singular' => 'গেটের লেখা',
            'fields' => ['kind' => 'কে এসেছেন', 'name' => 'নাম', 'mobile' => 'মোবাইল (না দিলেও চলে)', 'people' => 'কয়জন'],
            'options' => ['kind' => ['guest' => 'অতিথি', 'delivery' => 'ডেলিভারি', 'worker' => 'মিস্ত্রি বা কাজের লোক', 'other' => 'অন্য']],
            'help' => ['name' => 'শুধু নাম। NID বা অন্য কাগজের নম্বর লিখবেন না।', 'mobile' => 'দিতে না চাইলে খালি রাখুন।'],
        ],
        'en' => [
            'title' => 'Gate book', 'singular' => 'Gate book line',
            'fields' => ['kind' => 'Who came', 'name' => 'Name', 'mobile' => 'Mobile (may stay empty)', 'people' => 'How many people'],
            'options' => ['kind' => ['guest' => 'Guest', 'delivery' => 'Delivery', 'worker' => 'Repair or household worker', 'other' => 'Other']],
            'help' => ['name' => 'Only the name. Never write the number of an NID or another paper.', 'mobile' => 'Leave it empty if they do not want to give it.'],
        ],
    ],

    'examples' => [
        ['kind' => 'guest', 'name' => 'করিম সাহেব', 'mobile' => '01711000801', 'people' => 2],
        ['kind' => 'delivery', 'name' => 'কুরিয়ারের লোক', 'people' => 1],
    ],
];
