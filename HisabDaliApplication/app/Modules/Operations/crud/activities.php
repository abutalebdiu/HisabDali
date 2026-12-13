<?php

// M41.02 Activity log (generic) and M06.02 field work (SRS R1 Part 3a
// M41.02, Part 3b M06.02, page PG-A23 form and PG-W06 list). Business
// panel. App\Models\Activity is shared (M07 labour and M08 harvest read it),
// so the model and its migration live in app/Models and database/migrations.
// Generated with: php artisan hisab:crud activities. Hand-added after
// generating (keep when regenerating; do not run --force): the type's own
// fields through CustomFields (attributes JSONB); the cycle's plot is the
// activity's plot except for a seedbed (BR-M06.02-02); quantity only for
// area and hour types; a cash cost can post an expense through Posting
// (Dr the type's heading / Cr the payment account, with operation_id and
// asset_id); the linked planned task is marked done; the first activity
// starts a planned cycle (FR-M06.01-12); cancel with a reason reverses the
// posting and reopens the task; no delete; edit by the update key or by
// update_own on the same Dhaka day.

return [
    'model' => 'Activity',
    'shared_model' => true,
    'table' => 'activities',
    'route' => 'activities',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M41.02',
    'permission' => 'agri.crop_cycle.activity',
    'order_by' => ['done_on' => 'desc'],

    'fields' => [
        'operation_id' => ['type' => 'relation', 'model' => 'Operation', 'table' => 'operations'],
        'activity_type' => ['type' => 'select', 'options' => ['land_preparation', 'seedbed', 'sowing', 'transplanting', 'irrigation', 'fertilizer', 'pesticide', 'weeding', 'other'], 'required' => true],
        'done_on' => ['type' => 'date', 'required' => true],
        'asset_id' => ['type' => 'relation', 'model' => 'Asset', 'table' => 'assets'],
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'list' => false, 'help' => true],
        'qty' => ['type' => 'quantity'],
        'cost' => ['type' => 'money_or_zero', 'help' => true],
        'notes' => ['type' => 'longtext', 'max' => 500, 'searchable' => true, 'list' => false],
        'status' => ['type' => 'select', 'options' => ['done', 'cancelled'], 'form' => false, 'default' => 'done'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'মাঠের কাজ',
            'singular' => 'কাজ',
            'fields' => [
                'operation_id' => 'কোন চক্র', 'activity_type' => 'কী কাজ', 'done_on' => 'তারিখ', 'asset_id' => 'কোন জমি',
                'party_id' => 'কে করেছে', 'qty' => 'পরিমাণ', 'cost' => 'খরচ', 'notes' => 'নোট', 'status' => 'অবস্থা',
            ],
            'options' => [
                'activity_type' => [
                    'land_preparation' => 'জমি তৈরি', 'seedbed' => 'বীজতলা', 'sowing' => 'বপন', 'transplanting' => 'রোপণ',
                    'irrigation' => 'সেচ', 'fertilizer' => 'সার দেওয়া', 'pesticide' => 'বালাইনাশক দেওয়া', 'weeding' => 'নিড়ানি', 'other' => 'অন্যান্য কাজ',
                ],
                'status' => ['done' => 'করা হয়েছে', 'cancelled' => 'বাতিল'],
            ],
            'help' => [
                'party_id' => 'এখানে নাম দিলে মজুরি হিসাব হয় না; মজুরি হাজিরায় লিখুন',
                'cost' => 'নগদ খরচ হলে লিখুন; চাইলে খরচ হিসাবেও তোলা যায়।',
            ],
        ],
        'en' => [
            'title' => 'Field work',
            'singular' => 'Activity',
            'fields' => [
                'operation_id' => 'Crop cycle', 'activity_type' => 'Work', 'done_on' => 'Date', 'asset_id' => 'Plot',
                'party_id' => 'Done by', 'qty' => 'Quantity', 'cost' => 'Cost', 'notes' => 'Note', 'status' => 'Status',
            ],
            'options' => [
                'activity_type' => [
                    'land_preparation' => 'Land preparation', 'seedbed' => 'Seedbed', 'sowing' => 'Sowing', 'transplanting' => 'Transplanting',
                    'irrigation' => 'Irrigation', 'fertilizer' => 'Fertiliser', 'pesticide' => 'Pesticide', 'weeding' => 'Weeding', 'other' => 'Other work',
                ],
                'status' => ['done' => 'Done', 'cancelled' => 'Cancelled'],
            ],
            'help' => [
                'party_id' => 'Naming someone here does not record wages; record wages as attendance',
                'cost' => 'Enter a cash cost; it can also be recorded as an expense.',
            ],
        ],
    ],

    // SRS samples: sowing 20 শতাংশ on 21/11/2026 and an irrigation of 4 hours.
    'examples' => [
        ['activity_type' => 'sowing', 'done_on' => '2026-11-21', 'qty' => '20', 'notes' => 'আলু বোনা হলো'],
        ['activity_type' => 'irrigation', 'done_on' => '2026-11-30', 'qty' => '4', 'cost' => '600', 'notes' => 'শ্যালো পাম্পে সেচ'],
    ],

    'menu' => false, // the lead's PanelMenu change links "মাঠের কাজ" here
];
