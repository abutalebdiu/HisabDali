<?php

// M31.01 / M31.03 Module catalogue and rollout (SRS R1 Part 2b M31.01,
// admin page PG-D12; rollout in the M24.10 sense, simplified to off / pilot
// districts / all). The 85 plan modules M01–M85 (Plan/01_Modules_SubModules.md).
// Names, layer, release, dependencies and "always on" come from the seeder
// (a release changes them, FR-M31.01-08: read-only here); the admin changes
// only the rollout, with a reason, kept in module_rollout_changes.
// Generated with: php artisan hisab:crud modules. Hand-added after generating
// (keep when regenerating): no add, no delete and no edit form; a rollout
// page with the district picker (App\Support\Site\Locations); dependency
// checks on the rollout; the business types that use each module.

return [
    'model' => 'PlatformModule',
    'table' => 'modules',
    'route' => 'modules',
    'area' => 'admin',
    'module' => 'M31.01',
    'permission' => 'admin.module',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        // Plan module code M01–M85, the same code business_modules.module holds.
        'key' => ['type' => 'text', 'max' => 10, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true],
        'name_bn' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'layer' => ['type' => 'select', 'required' => true, 'options' => ['core', 'ai', 'commerce', 'agri', 'transport', 'service', 'community', 'personal', 'shop', 'food', 'make', 'education', 'health']],
        // First release in which the module arrives.
        'release' => ['type' => 'select', 'required' => true, 'options' => ['r1', 'r2', 'r3', 'r4']],
        'status' => ['type' => 'select', 'required' => true, 'options' => ['built', 'coming'], 'default' => 'coming'],
        'always_on' => ['type' => 'boolean', 'list' => false],
        'rollout' => ['type' => 'select', 'required' => true, 'options' => ['off', 'pilot', 'all'], 'default' => 'off', 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 32767, 'required' => true, 'default' => 0, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'মডিউল ও রোলআউট',
            'singular' => 'মডিউল',
            'fields' => [
                'key' => 'কোড',
                'name_bn' => 'নাম (বাংলা)',
                'name_en' => 'নাম (ইংরেজি)',
                'layer' => 'স্তর',
                'release' => 'রিলিজ',
                'status' => 'তৈরি হয়েছে?',
                'always_on' => 'সবসময় চালু',
                'rollout' => 'কাদের জন্য চালু',
                'sort' => 'ক্রম',
            ],
            'options' => [
                'layer' => [
                    'core' => 'মূল (Core)', 'ai' => 'AI', 'commerce' => 'অনলাইন বেচা-কেনা', 'agri' => 'কৃষি', 'transport' => 'পরিবহন',
                    'service' => 'সেবা', 'community' => 'সমিতি', 'personal' => 'ব্যক্তিগত', 'shop' => 'দোকান', 'food' => 'খাবার',
                    'make' => 'উৎপাদন', 'education' => 'শিক্ষা', 'health' => 'স্বাস্থ্য',
                ],
                'release' => ['r1' => 'R1', 'r2' => 'R2', 'r3' => 'R3', 'r4' => 'R4'],
                'status' => ['built' => 'তৈরি', 'coming' => 'আসছে'],
                'rollout' => ['off' => 'বন্ধ', 'pilot' => 'কিছু জেলায় (পাইলট)', 'all' => 'সবার জন্য'],
            ],
            'help' => [
                'rollout' => 'বন্ধ: কোনো ব্যবসা চালু করতে পারে না। পাইলট: শুধু বাছাই করা জেলার ব্যবসা। সবার জন্য: সব ব্যবসা।',
            ],
        ],
        'en' => [
            'title' => 'Modules and rollout',
            'singular' => 'Module',
            'fields' => [
                'key' => 'Code',
                'name_bn' => 'Name (Bangla)',
                'name_en' => 'Name (English)',
                'layer' => 'Layer',
                'release' => 'Release',
                'status' => 'Built?',
                'always_on' => 'Always on',
                'rollout' => 'Turned on for',
                'sort' => 'Sort order',
            ],
            'options' => [
                'layer' => [
                    'core' => 'Core', 'ai' => 'AI', 'commerce' => 'Commerce', 'agri' => 'Agriculture', 'transport' => 'Transport',
                    'service' => 'Services', 'community' => 'Associations', 'personal' => 'Personal', 'shop' => 'Shops', 'food' => 'Food',
                    'make' => 'Making', 'education' => 'Education', 'health' => 'Health',
                ],
                'release' => ['r1' => 'R1', 'r2' => 'R2', 'r3' => 'R3', 'r4' => 'R4'],
                'status' => ['built' => 'Built', 'coming' => 'Coming'],
                'rollout' => ['off' => 'Off', 'pilot' => 'Some districts (pilot)', 'all' => 'Everyone'],
            ],
            'help' => [
                'rollout' => 'Off: no business can turn it on. Pilot: only businesses in the chosen districts. Everyone: every business.',
            ],
        ],
    ],

    'examples' => [
        ['key' => 'M05', 'name_bn' => 'জমি ও খামার', 'name_en' => 'Farm & Land', 'layer' => 'agri', 'release' => 'r1', 'status' => 'coming', 'always_on' => false, 'rollout' => 'off', 'sort' => 50],
        ['key' => 'M06', 'name_bn' => 'ফসলের মৌসুম ও কাজ', 'name_en' => 'Crop Cycle & Activity', 'layer' => 'agri', 'release' => 'r1', 'status' => 'coming', 'always_on' => false, 'rollout' => 'off', 'sort' => 60],
    ],
];
