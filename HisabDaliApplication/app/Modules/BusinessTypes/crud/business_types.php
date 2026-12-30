<?php

// M31.02 Business types and their module preset (SRS R1 Part 2b M31.02,
// admin page PG-D11). Until now the 46 types lived in code
// (App\Support\Site\SiteContent::businessTypes() and BusinessGuide::rows());
// this table holds them so the admin can change names, order, status and the
// preset without a release. BusinessTypeCatalog reads it, and falls back to
// the code lists while the table is empty.
// Generated with: php artisan hisab:crud business_types. Hand-added after
// generating (keep when regenerating): no delete; since batch 49 an admin can
// add a type the code does not know (create, _form), the preset (own / on at sign-up / optional
// module codes) and the menu labels as JSON, a reason for every save
// (FR-M31.02-07) kept in business_type_changes, the group filter.

return [
    'model' => 'BusinessType',
    'table' => 'business_types',
    'route' => 'business_types',
    'area' => 'admin',
    'module' => 'M31.02',
    'permission' => 'admin.business_type',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'name_en' => 'asc'],

    'fields' => [
        // The code used in businesses.type (farm, retail ...). Set by a release, never changed.
        'key' => ['type' => 'code', 'max' => 40, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true],
        'name_bn' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'group' => ['type' => 'select', 'required' => true, 'options' => ['shop', 'farm', 'service', 'make', 'transport', 'edu_health', 'community', 'personal']],
        // An emoji, as on the website cards.
        'icon' => ['type' => 'text', 'max' => 16, 'required' => true, 'list' => false, 'help' => true],
        // Plan release in which the type's own modules arrive.
        'release' => ['type' => 'select', 'required' => true, 'options' => ['r1', 'r2', 'r3', 'r4'], 'form' => false],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 999, 'required' => true, 'default' => 100],
        'status' => ['type' => 'select', 'required' => true, 'options' => ['open', 'coming', 'closed'], 'default' => 'coming', 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ব্যবসার ধরন',
            'singular' => 'ব্যবসার ধরন',
            'fields' => [
                'key' => 'কোড',
                'name_bn' => 'নাম (বাংলা)',
                'name_en' => 'নাম (ইংরেজি)',
                'group' => 'দল',
                'icon' => 'আইকন',
                'release' => 'রিলিজ',
                'sort' => 'ক্রম',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'group' => [
                    'shop' => 'দোকান ও বেচা-কেনা', 'farm' => 'কৃষি ও খামার', 'service' => 'সেবা ব্যবসা', 'make' => 'কারখানা ও উৎপাদন',
                    'transport' => 'পরিবহন', 'edu_health' => 'শিক্ষা ও চিকিৎসা', 'community' => 'সমিতি ও প্রতিষ্ঠান', 'personal' => 'ব্যক্তিগত ও পরিবার',
                ],
                'release' => ['r1' => 'R1', 'r2' => 'R2', 'r3' => 'R3', 'r4' => 'R4'],
                'status' => ['open' => 'খোলা', 'coming' => 'শীঘ্রই', 'closed' => 'বন্ধ'],
            ],
            'help' => [
                'icon' => 'একটি ইমোজি, যেমন 🌾। ওয়েবসাইট আর ধরন বাছাইয়ের কার্ডে দেখা যায়।',
                'status' => 'খোলা: নতুন ব্যবসা এই ধরন বাছতে পারে। শীঘ্রই: দেখা যায়, বাছা যায় না। বন্ধ: কোথাও দেখা যায় না।',
            ],
        ],
        'en' => [
            'title' => 'Business types',
            'singular' => 'Business type',
            'fields' => [
                'key' => 'Code',
                'name_bn' => 'Name (Bangla)',
                'name_en' => 'Name (English)',
                'group' => 'Group',
                'icon' => 'Icon',
                'release' => 'Release',
                'sort' => 'Sort order',
                'status' => 'Status',
            ],
            'options' => [
                'group' => [
                    'shop' => 'Shops and trade', 'farm' => 'Farming', 'service' => 'Services', 'make' => 'Making and factories',
                    'transport' => 'Transport', 'edu_health' => 'Education and health', 'community' => 'Associations and institutions', 'personal' => 'Personal and family',
                ],
                'release' => ['r1' => 'R1', 'r2' => 'R2', 'r3' => 'R3', 'r4' => 'R4'],
                'status' => ['open' => 'Open', 'coming' => 'Coming soon', 'closed' => 'Closed'],
            ],
            'help' => [
                'icon' => 'One emoji, for example 🌾. Shown on the website and on the type picker cards.',
                'status' => 'Open: new businesses can pick it. Coming soon: shown but cannot be picked. Closed: not shown anywhere.',
            ],
        ],
    ],

    'examples' => [
        ['key' => 'farm', 'name_bn' => 'কৃষি / খামার', 'name_en' => 'Farm', 'group' => 'farm', 'icon' => '🌾', 'release' => 'r1', 'sort' => 10, 'status' => 'open'],
        ['key' => 'retail', 'name_bn' => 'সাধারণ দোকান', 'name_en' => 'Retail shop', 'group' => 'shop', 'icon' => '🏪', 'release' => 'r2', 'sort' => 20, 'status' => 'coming'],
    ],
];
