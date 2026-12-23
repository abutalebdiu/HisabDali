<?php

// M29.01 Markets whose prices are kept: haat, bazar, arat and the wholesale
// markets of the cities, with their upazila and the days they sit.
// Generated with: php artisan hisab:crud price_markets. Hand-added after
// generating (keep when regenerating): the place is picked by district and
// upazila and its district and division are copied, what is sold there
// (the rows of its sheet), the tabs of the states, a proposal of a farmer
// is taken or refused with a reason, one with prices is closed and not
// deleted, audit.

return [
    'model' => 'PriceMarket',
    'table' => 'price_markets',
    'route' => 'price_markets',
    'area' => 'admin',
    'module' => 'M29.01',
    'permission' => 'admin.market_price',
    'menu' => false,
    'order_by' => ['position' => 'asc', 'name_bn' => 'asc'],

    'fields' => [
        'name_bn' => ['type' => 'text', 'min' => 2, 'max' => 100, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'min' => 2, 'max' => 100, 'required' => false, 'searchable' => true],
        'type' => ['type' => 'select', 'options' => ['haat', 'bazar', 'arat', 'city'], 'required' => true, 'default' => 'haat'],
        'upazila_id' => ['type' => 'relation', 'model' => 'Upazila', 'table' => 'upazilas', 'required' => true, 'help' => true],
        'days' => ['type' => 'checkboxes', 'options' => ['0', '1', '2', '3', '4', '5', '6'], 'help' => true],
        'state' => ['type' => 'select', 'options' => ['active', 'closed'], 'required' => true, 'default' => 'active', 'help' => true],
        'position' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'default' => 0, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'হাট ও বাজার',
            'singular' => 'বাজার',
            'fields' => ['name_bn' => 'নাম (বাংলা)', 'name_en' => 'নাম (ইংরেজি)', 'type' => 'ধরন', 'upazila_id' => 'উপজেলা', 'days' => 'যে দিন বসে', 'state' => 'অবস্থা', 'position' => 'ক্রম'],
            'options' => [
                'type' => ['haat' => 'হাট', 'bazar' => 'বাজার', 'arat' => 'আড়ত', 'city' => 'শহরের পাইকারি বাজার'],
                'days' => ['0' => 'রবি', '1' => 'সোম', '2' => 'মঙ্গল', '3' => 'বুধ', '4' => 'বৃহস্পতি', '5' => 'শুক্র', '6' => 'শনি'],
                'state' => ['active' => 'চালু', 'closed' => 'বন্ধ'],
            ],
            'help' => [
                'upazila_id' => 'আগে জেলা, তারপর উপজেলা।',
                'days' => 'কিছু না বাছলে ধরা হয় প্রতিদিন বসে।',
                'state' => 'বন্ধ করলে নতুন দাম জানানো যায় না, পুরোনো দাম থেকে যায়।',
            ],
        ],
        'en' => [
            'title' => 'Markets',
            'singular' => 'Market',
            'fields' => ['name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)', 'type' => 'Kind', 'upazila_id' => 'Upazila', 'days' => 'Days it sits', 'state' => 'State', 'position' => 'Order'],
            'options' => [
                'type' => ['haat' => 'Haat', 'bazar' => 'Bazar', 'arat' => 'Arat', 'city' => 'Wholesale market of a city'],
                'days' => ['0' => 'Sun', '1' => 'Mon', '2' => 'Tue', '3' => 'Wed', '4' => 'Thu', '5' => 'Fri', '6' => 'Sat'],
                'state' => ['active' => 'Open', 'closed' => 'Closed'],
            ],
            'help' => [
                'upazila_id' => 'First the district, then the upazila.',
                'days' => 'With none picked it counts as sitting every day.',
                'state' => 'When closed, no new prices can be told. Old prices stay.',
            ],
        ],
    ],

    'examples' => [
        ['name_bn' => 'নয়াহাট (নমুনা)', 'name_en' => 'Nayahat (sample)', 'type' => 'haat', 'days' => ['0', '3'], 'state' => 'active', 'position' => 10],
        ['name_bn' => 'বড় আড়ত (নমুনা)', 'name_en' => 'Big arat (sample)', 'type' => 'arat', 'days' => null, 'state' => 'active', 'position' => 20],
    ],
];
