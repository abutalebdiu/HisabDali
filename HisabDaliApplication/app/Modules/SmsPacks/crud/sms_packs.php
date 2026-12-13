<?php

// M24.12 SMS packs and prices (SRS R1 Part 7 §7.9, admin page PG-D40).
// The packs a business can buy (M32.08), such as ১০০, ৫০০, ১,০০০ and
// ৫,০০০ SMS, with the price of each, how long the SMS stay valid and the
// order on the list. The gateway (Bulk SMS BD) cost per segment and the
// margin are shown beside each pack.
// Generated with: php artisan hisab:crud sms_packs (by php /tmp/w/gen.php in
// the build box). Hand-added after generating (keep when regenerating):
// price kept in paisa (price_paisa), archive and restore in place of delete,
// one active pack per SMS count, the below-cost check (MSG-M24.12-01) with
// the confirm box for those who may approve it, the gateway cost page
// (settings row sms_packs.costs), the audit of every change, and the SMS
// sub-menu shared with grants, sender IDs and payments.

return [
    'model' => 'SmsPack',
    'table' => 'sms_packs',
    'route' => 'sms_packs',
    'area' => 'admin',
    'module' => 'M24.12',
    'permission' => 'admin.sms',
    'order_by' => ['sort' => 'asc', 'sms_count' => 'asc'],

    'fields' => [
        'name_bn' => ['type' => 'text', 'min' => 2, 'max' => 60, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'min' => 2, 'max' => 60, 'required' => true, 'searchable' => true],
        // One active pack per count (SRS unique scope: active packs).
        'sms_count' => ['type' => 'integer', 'min' => 1, 'max' => 1000000, 'required' => true, 'help' => true],
        // Stored as price_paisa by hand (money is paisa everywhere).
        'price' => ['type' => 'money', 'required' => true, 'help' => true],
        // 0 = never expires.
        'valid_days' => ['type' => 'integer', 'min' => 0, 'max' => 3650, 'required' => true, 'default' => 0, 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 999, 'default' => 0],
        'status' => ['type' => 'select', 'options' => ['active', 'archived'], 'form' => false, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'SMS প্যাক',
            'singular' => 'SMS প্যাক',
            'fields' => [
                'name_bn' => 'নাম (বাংলা)',
                'name_en' => 'নাম (ইংরেজি)',
                'sms_count' => 'কয়টি SMS',
                'price' => 'দাম',
                'valid_days' => 'কত দিন চলবে',
                'sort' => 'ক্রম',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'status' => ['active' => 'চালু', 'archived' => 'আর্কাইভ'],
            ],
            'help' => [
                'sms_count' => 'এক প্যাকে কয়টি SMS। একই সংখ্যার দুটি চালু প্যাক থাকতে পারে না।',
                'price' => 'পুরো প্যাকের দাম, টাকায়। দাম বদলালে শুধু নতুন অর্ডারে লাগবে।',
                'valid_days' => '০ দিলে কখনো শেষ হবে না।',
            ],
        ],
        'en' => [
            'title' => 'SMS packs',
            'singular' => 'SMS pack',
            'fields' => [
                'name_bn' => 'Name (Bangla)',
                'name_en' => 'Name (English)',
                'sms_count' => 'SMS count',
                'price' => 'Price',
                'valid_days' => 'Valid for (days)',
                'sort' => 'Order',
                'status' => 'Status',
            ],
            'options' => [
                'status' => ['active' => 'Active', 'archived' => 'Archived'],
            ],
            'help' => [
                'sms_count' => 'How many SMS in one pack. Two active packs cannot have the same count.',
                'price' => 'Price of the whole pack, in taka. A change applies to new orders only.',
                'valid_days' => '0 means it never expires.',
            ],
        ],
    ],

    // Plan/01 M32 decision: ৫০০টা ৳২০০, ১,০০০টা ৳৩৮০.
    'examples' => [
        ['name_bn' => '৫০০ SMS', 'name_en' => '500 SMS', 'sms_count' => 500, 'price' => '200', 'valid_days' => 0, 'sort' => 20],
        ['name_bn' => '১,০০০ SMS', 'name_en' => '1,000 SMS', 'sms_count' => 1000, 'price' => '380', 'valid_days' => 0, 'sort' => 30],
    ],

    'menu' => false,
];
