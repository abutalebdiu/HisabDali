<?php

// M31.06 Entity types (SRS R1 Part 2b M31.06, Part 1 §5.3 "entity_types",
// seed in Part 1 §5.5; admin page PG-D13). The kinds of record each shared
// table holds: asset land / machine / store, operation crop_cycle, document
// land_deed ... Each type may add its own fields (field_definitions).
// Generated with: php artisan hisab:crud entity_types. Hand-added after
// generating (keep when regenerating): the ten entities as tabs, new types
// only for document and activity (FR-M31.06-08, MSG-M31.06-07), type_key
// and entity never change, retire and restore in place of delete, a reason
// on every change, the audit event and fields.version + 1 (FR-M31.06-12),
// the field list of the type on the show page.

return [
    'model' => 'EntityType',
    // Read by assets, operations, documents, vouchers and the forms of every module, so the model stays in app/Models.
    'shared_model' => true,
    'table' => 'entity_types',
    'route' => 'entity_types',
    'area' => 'admin',
    'module' => 'M31.06',
    'permission' => 'admin.business_type',
    'order_by' => ['entity' => 'asc', 'sort' => 'asc'],

    'fields' => [
        // One of the ten entities (Part 1 §5.3 CHECK).
        'entity' => ['type' => 'select', 'required' => true, 'editable' => false, 'options' => ['business', 'asset', 'party', 'item', 'operation', 'activity', 'schedule', 'voucher', 'document', 'module_settings'], 'help' => true],
        // Stable code, never renamed (^[a-z][a-z0-9_]{1,39}$).
        'type_key' => ['type' => 'code', 'max' => 40, 'required' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'name_bn' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        // Plan module code (M05 ...): the type is hidden when the module is off.
        'module_key' => ['type' => 'code', 'max' => 10, 'required' => true, 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 999, 'required' => true, 'default' => 100],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ধরন ও ঘর',
            'singular' => 'ধরন',
            'fields' => [
                'entity' => 'কোন তালিকা',
                'type_key' => 'কোড',
                'name_bn' => 'নাম (বাংলা)',
                'name_en' => 'নাম (ইংরেজি)',
                'module_key' => 'মডিউল',
                'sort' => 'ক্রম',
            ],
            'options' => [
                'entity' => [
                    'business' => 'ব্যবসা', 'asset' => 'সম্পদ', 'party' => 'পার্টি', 'item' => 'পণ্য',
                    'operation' => 'কাজের চক্র', 'activity' => 'দৈনিক কাজ', 'schedule' => 'সময়সূচি',
                    'voucher' => 'লেনদেন', 'document' => 'কাগজপত্র', 'module_settings' => 'মডিউলের সেটিং',
                ],
            ],
            'help' => [
                'entity' => 'কোন তালিকার ধরন, যেমন সম্পদ বা কাগজপত্র।',
                'type_key' => 'ছোট হাতের ইংরেজি অক্ষর, অঙ্ক আর _ । পরে আর বদলানো যায় না।',
                'module_key' => 'এই মডিউল বন্ধ থাকলে ধরনটি দেখা যাবে না।',
            ],
        ],
        'en' => [
            'title' => 'Entity types and fields',
            'singular' => 'Type',
            'fields' => [
                'entity' => 'Entity',
                'type_key' => 'Code',
                'name_bn' => 'Name (Bangla)',
                'name_en' => 'Name (English)',
                'module_key' => 'Module',
                'sort' => 'Order',
            ],
            'options' => [
                'entity' => [
                    'business' => 'Business', 'asset' => 'Asset', 'party' => 'Party', 'item' => 'Item',
                    'operation' => 'Operation', 'activity' => 'Activity', 'schedule' => 'Schedule',
                    'voucher' => 'Voucher', 'document' => 'Document', 'module_settings' => 'Module settings',
                ],
            ],
            'help' => [
                'entity' => 'Which list the type belongs to, for example assets or documents.',
                'type_key' => 'Lower-case English letters, digits and _. It can never change later.',
                'module_key' => 'The type is hidden while this module is off.',
            ],
        ],
    ],

    // Sample rows for the generated test (Part 1 §5.5 seed).
    'examples' => [
        ['entity' => 'document', 'type_key' => 'pond_lease', 'name_bn' => 'পুকুর লিজের চুক্তি', 'name_en' => 'Pond lease agreement', 'module_key' => 'M34', 'sort' => 100],
        ['entity' => 'activity', 'type_key' => 'fish_feeding', 'name_bn' => 'মাছের খাবার দেওয়া', 'name_en' => 'Fish feeding', 'module_key' => 'M41', 'sort' => 110],
    ],
];
