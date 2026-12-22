<?php

// M19.04 Courier companies: what they take, how heavy, where, for how much,
// and how HisabDali talks to them. Generated with: php artisan hisab:crud
// couriers. Hand-added after generating (keep when regenerating): the kinds
// of goods not taken are those of delivery_classes; the tracking address
// needs {no}; saving through Couriers (audit); no delete once a parcel went
// with it; the areas of a company have a page of their own (courier_areas).

return [
    'model' => 'Courier',
    'table' => 'couriers',
    'route' => 'couriers',
    'area' => 'admin',
    'module' => 'M19.04',
    'permission' => 'admin.courier',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'name_bn' => 'asc'],

    'fields' => [
        'key' => ['type' => 'code', 'max' => 30, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true, 'list' => false],
        'name_bn' => ['type' => 'text', 'max' => 100, 'required' => true, 'unique' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true, 'list' => false],
        'driver' => ['type' => 'select', 'options' => ['none', 'steadfast', 'pathao'], 'required' => true, 'default' => 'none', 'help' => true],
        'phone' => ['type' => 'text', 'max' => 40, 'list' => false],
        'track_url' => ['type' => 'text', 'max' => 200, 'help' => true, 'list' => false],
        'covers' => ['type' => 'select', 'options' => ['all', 'listed'], 'required' => true, 'default' => 'all', 'help' => true],
        'cod' => ['type' => 'boolean', 'default' => true],
        'cod_percent' => ['type' => 'percent', 'help' => true, 'list' => false],
        'max_kg' => ['type' => 'integer', 'min' => 1, 'max' => 10000, 'help' => true],
        'not_take' => ['type' => 'checkboxes', 'options' => ['perishable', 'food', 'feed'], 'help' => true, 'list' => false],
        'charge_district' => ['type' => 'integer', 'min' => 0, 'max' => 20000, 'help' => true],
        'charge_division' => ['type' => 'integer', 'min' => 0, 'max' => 20000, 'list' => false],
        'charge_country' => ['type' => 'integer', 'min' => 0, 'max' => 20000],
        'extra_kg' => ['type' => 'integer', 'min' => 0, 'max' => 20000, 'help' => true, 'list' => false],
        'late_days' => ['type' => 'integer', 'min' => 1, 'max' => 60, 'required' => true, 'default' => 3, 'help' => true, 'list' => false],
        'active' => ['type' => 'boolean', 'default' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'required' => true, 'default' => 10, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কুরিয়ার কোম্পানি',
            'singular' => 'কুরিয়ার',
            'fields' => [
                'key' => 'কোড', 'name_bn' => 'নাম (বাংলা)', 'name_en' => 'নাম (ইংরেজি)', 'driver' => 'যেভাবে যোগাযোগ', 'phone' => 'ফোন', 'track_url' => 'কোথায় আছে দেখার ঠিকানা',
                'covers' => 'কোথায় যায়', 'cod' => 'ক্রেতার কাছ থেকে টাকা নেয়', 'cod_percent' => 'টাকা আনার চার্জ (%)', 'max_kg' => 'সর্বোচ্চ কেজি', 'not_take' => 'যেসব পণ্য নেয় না',
                'charge_district' => 'নিজ জেলায় ১ কেজি পর্যন্ত (৳)', 'charge_division' => 'নিজ বিভাগে ১ কেজি পর্যন্ত (৳)', 'charge_country' => 'সারা দেশে ১ কেজি পর্যন্ত (৳)', 'extra_kg' => 'বাড়তি প্রতি কেজি (৳)',
                'late_days' => 'কত দিন খবর না এলে দেরি', 'active' => 'চালু', 'sort' => 'ক্রম',
            ],
            'options' => [
                'driver' => ['none' => 'হাতে লেখা', 'steadfast' => 'Steadfast-এর API', 'pathao' => 'Pathao-র API'],
                'covers' => ['all' => 'সব জায়গায়, বাদ দেওয়া এলাকা ছাড়া', 'listed' => 'শুধু তালিকার এলাকায়'],
                'not_take' => ['perishable' => 'পচনশীল', 'food' => 'খাবার', 'feed' => 'পশুখাদ্য'],
            ],
            'help' => [
                'key' => 'ছোট ইংরেজি অক্ষর, যেমন sundarban। পরে বদলানো যায় না।',
                'driver' => 'API থাকলে বিক্রেতা নিজের অ্যাকাউন্টের key দিয়ে এখান থেকেই পার্সেল বুক করতে পারেন।',
                'track_url' => 'https দিয়ে শুরু, আর যেখানে ট্র্যাকিং নম্বর বসবে সেখানে {no}। খালি রাখলে শুধু নম্বর দেখায়।',
                'covers' => 'এলাকা ঠিক করার পেজ আলাদা, সংরক্ষণের পরে পাবেন।',
                'cod_percent' => 'আনুমানিক খরচ দেখাতে লাগে। খালি মানে জানা নেই।',
                'max_kg' => 'এর বেশি ওজন জানা থাকলে এই কুরিয়ার বাছা যাবে না। খালি রাখলে সীমা নেই।',
                'not_take' => 'এসব পণ্য থাকলে এই কুরিয়ার বাছা যাবে না।',
                'charge_district' => 'বিক্রেতাকে আনুমানিক খরচ দেখাতে লাগে। ক্রেতার delivery charge এতে বদলায় না।',
                'extra_kg' => '১ কেজির উপরে প্রতি শুরু হওয়া কেজিতে।',
                'late_days' => 'এত দিন নতুন খবর না এলে বিক্রেতা আর অ্যাডমিন দেখবেন।',
            ],
        ],
        'en' => [
            'title' => 'Courier companies',
            'singular' => 'Courier',
            'fields' => [
                'key' => 'Code', 'name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)', 'driver' => 'How we talk to them', 'phone' => 'Phone', 'track_url' => 'Address to follow a parcel',
                'covers' => 'Where they go', 'cod' => 'Collects money from the buyer', 'cod_percent' => 'Charge for collecting (%)', 'max_kg' => 'Most kg', 'not_take' => 'Goods they do not take',
                'charge_district' => 'Own district, up to 1 kg (৳)', 'charge_division' => 'Own division, up to 1 kg (৳)', 'charge_country' => 'Whole country, up to 1 kg (৳)', 'extra_kg' => 'Each kg more (৳)',
                'late_days' => 'Days without news that are too many', 'active' => 'On', 'sort' => 'Order',
            ],
            'options' => [
                'driver' => ['none' => 'Written by hand', 'steadfast' => 'Steadfast API', 'pathao' => 'Pathao API'],
                'covers' => ['all' => 'Everywhere but the areas left out', 'listed' => 'Only the areas on the list'],
                'not_take' => ['perishable' => 'Perishable', 'food' => 'Food', 'feed' => 'Animal feed'],
            ],
            'help' => [
                'key' => 'Small English letters, for example sundarban. It cannot be changed later.',
                'driver' => 'With an API a seller books parcels from here, with the keys of their own account.',
                'track_url' => 'Starts with https, with {no} where the tracking number goes. Empty = only the number is shown.',
                'covers' => 'The areas have a page of their own, after saving.',
                'cod_percent' => 'Used to show the likely cost. Empty = not known.',
                'max_kg' => 'Above this, when the weight is known, this courier cannot be chosen. Empty = no limit.',
                'not_take' => 'With such goods in the order this courier cannot be chosen.',
                'charge_district' => 'Used to show the seller the likely cost. The buyer\'s delivery charge does not change with it.',
                'extra_kg' => 'For each started kg above 1 kg.',
                'late_days' => 'With no news for this long the seller and the admin see it.',
            ],
        ],
    ],

    'examples' => [
        ['key' => 'test_one', 'name_bn' => 'পরীক্ষা কুরিয়ার', 'name_en' => 'Test courier', 'driver' => 'none', 'phone' => '16999', 'track_url' => 'https://one.example.com/t/{no}', 'covers' => 'all', 'cod' => true, 'cod_percent' => '1.00', 'max_kg' => 30, 'not_take' => [], 'charge_district' => 60, 'charge_division' => 90, 'charge_country' => 120, 'extra_kg' => 20, 'late_days' => 3, 'active' => true, 'sort' => 70],
        ['key' => 'test_two', 'name_bn' => 'দ্বিতীয় কুরিয়ার', 'name_en' => 'Second courier', 'driver' => 'steadfast', 'phone' => '09600000000', 'track_url' => 'https://two.example.com/{no}', 'covers' => 'listed', 'cod' => false, 'cod_percent' => '0.50', 'max_kg' => 10, 'not_take' => ['food'], 'charge_district' => 70, 'charge_division' => 100, 'charge_country' => 130, 'extra_kg' => 15, 'late_days' => 5, 'active' => true, 'sort' => 80],
    ],
];
