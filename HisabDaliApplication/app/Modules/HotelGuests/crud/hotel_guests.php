<?php

// M69.03 The guest book of a hotel. Definition for: php artisan hisab:crud hotel_guests.
// Changed by hand after that (batch 41; keep when regenerating): only the list and the plain fields started here. Names and places stand encrypted in data_enc (no search in
// SQL), rows are written by Support\Guests with the check-in, the identity paper is a page of its own behind PaperGate, and there is never a number of a paper or a mobile.

return [
    'model' => 'HotelGuest',
    'table' => 'hotel_guests',
    'route' => 'hotel_guests',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M69.03',
    'permission' => 'service.hotel.guest',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        // Encrypted by hand afterwards: read through HotelGuest::words(), searched in PHP for the days shown.
        'name' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true, 'list' => true],
        'age_group' => ['type' => 'select', 'options' => ['adult', 'child'], 'required' => true, 'list' => true],
        'why' => ['type' => 'select', 'options' => ['travel', 'work', 'treatment', 'family', 'other'], 'list' => true],
        'foreign' => ['type' => 'boolean', 'list' => true],
        'seen_kind' => ['type' => 'select', 'options' => ['nid', 'passport', 'birth', 'licence', 'other'], 'help' => true],
        'seen_same' => ['type' => 'boolean', 'list' => false],
        'signed' => ['type' => 'boolean', 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'অতিথির খাতা', 'singular' => 'অতিথি',
            'fields' => ['name' => 'অতিথির নাম', 'age_group' => 'বড় না শিশু', 'why' => 'কেন এসেছেন', 'foreign' => 'বিদেশি', 'seen_kind' => 'কোন কাগজ দেখেছেন', 'seen_same' => 'মিলিয়ে দেখেছি', 'signed' => 'খাতায় সই দিয়েছেন'],
            'options' => [
                'age_group' => ['adult' => 'বড়', 'child' => 'শিশু'],
                'why' => ['travel' => 'বেড়ানো', 'work' => 'কাজ', 'treatment' => 'চিকিৎসা', 'family' => 'পরিবার', 'other' => 'অন্য'],
                'seen_kind' => ['nid' => 'জাতীয় পরিচয়পত্র (NID)', 'passport' => 'পাসপোর্ট', 'birth' => 'জন্মনিবন্ধন', 'licence' => 'ড্রাইভিং লাইসেন্স', 'other' => 'অন্য কাগজ'],
            ],
            'help' => ['seen_kind' => 'শুধু কোন কাগজ দেখেছেন। নম্বর লিখবেন না।'],
        ],
        'en' => [
            'title' => 'Guest book', 'singular' => 'Guest',
            'fields' => ['name' => 'Name of the guest', 'age_group' => 'Adult or child', 'why' => 'Why here', 'foreign' => 'Foreign guest', 'seen_kind' => 'Which paper you looked at', 'seen_same' => 'I compared it', 'signed' => 'Signed the paper register'],
            'options' => [
                'age_group' => ['adult' => 'Adult', 'child' => 'Child'],
                'why' => ['travel' => 'Travel', 'work' => 'Work', 'treatment' => 'Treatment', 'family' => 'Family', 'other' => 'Other'],
                'seen_kind' => ['nid' => 'National identity card (NID)', 'passport' => 'Passport', 'birth' => 'Birth registration', 'licence' => 'Driving licence', 'other' => 'Another paper'],
            ],
            'help' => ['seen_kind' => 'Only which paper you looked at. Write no number.'],
        ],
    ],

    'examples' => [
        ['name' => 'নমুনা অতিথি', 'age_group' => 'adult', 'why' => 'travel', 'foreign' => false, 'seen_kind' => 'nid', 'seen_same' => true, 'signed' => true],
        ['name' => 'নমুনা শিশু', 'age_group' => 'child', 'why' => 'family', 'foreign' => false, 'seen_kind' => 'birth', 'seen_same' => true, 'signed' => false],
    ],
];
