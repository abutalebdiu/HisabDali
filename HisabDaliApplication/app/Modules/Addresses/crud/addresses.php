<?php

// M03.10 Saved addresses of a person (home, shop, office), picked with one
// tap at checkout (M17.02) and booking.
// The generator (php artisan hisab:crud addresses) only knows the panel and
// the admin area, so the files were written by hand in its shape for
// the website's account area (/account/addresses, routes account.addresses.*,
// views in the site layout). Not in this definition: user_id and
// one default per user (a partial unique index), the upazila checked against
// its district, the limit of saved addresses, only the person's own rows, and
// audit events without the address line (BR-M03.10-03).

return [
    'model' => 'UserAddress',
    'table' => 'user_addresses',
    'route' => 'addresses',
    'area' => 'panel',
    'menu' => false,
    'module' => 'M03.10',
    'order_by' => ['is_default' => 'desc', 'created_at' => 'desc'],

    'fields' => [
        'label' => ['type' => 'text', 'max' => 30, 'required' => true, 'default' => 'বাসা', 'searchable' => true, 'help' => true],
        'district' => ['type' => 'text', 'max' => 30, 'required' => true],
        'upazila' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true],
        'address_line' => ['type' => 'text', 'max' => 300, 'required' => true, 'searchable' => true, 'help' => true],
        'is_default' => ['type' => 'boolean', 'default' => false, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'আমার ঠিকানা',
            'singular' => 'ঠিকানা',
            'fields' => [
                'label' => 'নাম', 'district' => 'জেলা', 'upazila' => 'উপজেলা / সিটি কর্পোরেশন', 'address_line' => 'ঠিকানা', 'is_default' => 'এটাই মূল ঠিকানা',
            ],
            'options' => [],
            'help' => [
                'label' => 'যেমন: বাসা, দোকান, অফিস।',
                'address_line' => 'বাড়ি, রাস্তা, গ্রাম বা এলাকা, পাশে কী আছে।',
                'is_default' => 'অর্ডারের সময় এই ঠিকানা আগে থেকে বসানো থাকবে।',
            ],
        ],
        'en' => [
            'title' => 'My addresses',
            'singular' => 'Address',
            'fields' => [
                'label' => 'Name', 'district' => 'District', 'upazila' => 'Upazila / City Corporation', 'address_line' => 'Address', 'is_default' => 'This is my default address',
            ],
            'options' => [],
            'help' => [
                'label' => 'For example: Home, Shop, Office.',
                'address_line' => 'House, road, village or area, and what is near it.',
                'is_default' => 'This address is filled in when you order.',
            ],
        ],
    ],

    'examples' => [
        ['label' => 'বাসা', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address_line' => 'বাড়ি ১২, কলেজ রোড', 'is_default' => true],
        ['label' => 'দোকান', 'district' => 'naogaon', 'upazila' => 'নওগাঁ সদর', 'address_line' => 'বাজার রোড, পুরাতন বাসস্ট্যান্ড', 'is_default' => false],
    ],
];
