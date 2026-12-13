<?php

// M04.04 Activity types (admin). The kinds of work a business records
// (সেচ, সার দেওয়া, শ্রমিকের হাজিরা ...), seed list in SRS R1 Part 1 §5.6
// "Activity types". Each belongs to a module and shows only to businesses
// that have that module on (FR-M04.04-01). Businesses add none in R1
// (OI-41); the type "other" with a title covers anything else.
// Generated with: php artisan hisab:crud activity_types. Hand-added after
// generating (keep when regenerating): the key never changes; retire and
// restore in place of delete (SRS: entity types are retired, never
// deleted); the default unit is picked from the units list. Stand-in for
// the M31.06 entity_types table (entity "activity"), which is not built yet.

return [
    'model' => 'ActivityType',
    'table' => 'activity_types',
    'route' => 'activity_types',
    'area' => 'admin',
    'module' => 'M04.04',
    'permission' => 'admin.master_data',
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'key' => ['type' => 'code', 'max' => 40, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'name_bn' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        // Plan module code, for example M06 (crop seasons and work) or M07 (labour and machines).
        'module' => ['type' => 'code', 'max' => 10, 'required' => true, 'help' => true],
        'default_unit_id' => ['type' => 'relation', 'model' => 'Unit', 'table' => 'units', 'help' => true],
        'plannable' => ['type' => 'boolean', 'help' => true, 'list' => false],
        'needs_title' => ['type' => 'boolean', 'help' => true, 'list' => false],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 32767, 'required' => true, 'default' => 0],
        'status' => ['type' => 'select', 'options' => ['active', 'retired'], 'form' => false, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কাজের ধরন',
            'singular' => 'কাজের ধরন',
            'fields' => ['key' => 'কী', 'name_bn' => 'বাংলা নাম', 'name_en' => 'ইংরেজি নাম', 'module' => 'মডিউল', 'default_unit_id' => 'সাধারণ একক', 'plannable' => 'আগে থেকে পরিকল্পনা করা যায়', 'needs_title' => 'শিরোনাম লাগবে', 'sort' => 'ক্রম', 'status' => 'অবস্থা'],
            'options' => ['status' => ['active' => 'চালু', 'retired' => 'বাদ']],
            'help' => [
                'key' => 'ইংরেজি ছোট হাতের অক্ষর আর _, যেমন irrigation। পরে বদলানো যায় না।',
                'module' => 'যে মডিউল চালু থাকলে ধরনটি দেখা যাবে, যেমন M06 বা M07।',
                'default_unit_id' => 'পরিমাণ কোন এককে লেখা হয়, যেমন সেচ ঘণ্টায়। না লাগলে খালি রাখুন।',
                'plannable' => 'কাজের তালিকায় আগে থেকে রাখা যায় কিনা।',
                'needs_title' => '"অন্যান্য" ধরনের কাজে নাম লিখতে হবে।',
            ],
        ],
        'en' => [
            'title' => 'Activity types',
            'singular' => 'Activity type',
            'fields' => ['key' => 'Key', 'name_bn' => 'Bangla name', 'name_en' => 'English name', 'module' => 'Module', 'default_unit_id' => 'Usual unit', 'plannable' => 'Can be planned', 'needs_title' => 'Needs a title', 'sort' => 'Order', 'status' => 'Status'],
            'options' => ['status' => ['active' => 'Active', 'retired' => 'Retired']],
            'help' => [
                'key' => 'Lower-case letters and _, for example irrigation. Cannot change later.',
                'module' => 'The type shows when this module is on, for example M06 or M07.',
                'default_unit_id' => 'The unit the quantity is written in, for example hours for irrigation. Leave empty if none.',
                'plannable' => 'Whether the work can be put on a plan ahead.',
                'needs_title' => 'Work of type "other" needs a name.',
            ],
        ],
    ],

    'examples' => [
        ['key' => 'irrigation', 'name_bn' => 'সেচ', 'name_en' => 'Irrigation', 'module' => 'M06', 'plannable' => true, 'needs_title' => false, 'sort' => 50],
        ['key' => 'machine_use', 'name_bn' => 'যন্ত্র ব্যবহার', 'name_en' => 'Machine use', 'module' => 'M07', 'plannable' => false, 'needs_title' => false, 'sort' => 100],
    ],
];
