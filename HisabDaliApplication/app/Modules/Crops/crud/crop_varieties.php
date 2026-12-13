<?php

// M04.01 Crop varieties (SRS R1 Part 2a M04.01, PG-D08). Kept on the crop's
// own page: /admin/crops/{crop} lists them, adds one and edits one.
// Generated with: php artisan hisab:crud crop_varieties, then hand-edited:
// routes nested under the crop (admin.crops.varieties.*), no list or details
// page of its own, archive and restore in place of delete, the name is
// unique within its crop, days to harvest within config('hisabdali.crops.duration_days').

return [
    'model' => 'CropVariety',
    // Crop cycles and harvests point at a variety, so the model stays in app/Models.
    'shared_model' => true,
    'table' => 'crop_varieties',
    'route' => 'crop_varieties',
    'area' => 'admin',
    'module' => 'M04.01',
    'permission' => 'admin.master_data',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'name_bn' => 'asc'],

    'fields' => [
        'crop_id' => ['type' => 'relation', 'model' => 'Crop', 'table' => 'crops', 'required' => true, 'form' => false],
        'name_bn' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true, 'help' => true],
        'name_en' => ['type' => 'text', 'max' => 120, 'searchable' => true],
        // Short code as written on the seed bag, for example "BRRI dhan28" or "BARI Alu-7".
        'short_code' => ['type' => 'text', 'max' => 40, 'searchable' => true, 'help' => true],
        // SRS attributes.duration_days: 20 to 400.
        'duration_days' => ['type' => 'integer', 'min' => 20, 'max' => 400, 'help' => true],
        'seasons' => ['type' => 'checkboxes', 'options' => ['rabi', 'kharif1', 'kharif2']],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 32767, 'required' => true, 'default' => 0],
        'status' => ['type' => 'select', 'options' => ['active', 'archived'], 'form' => false, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'জাত',
            'singular' => 'জাত',
            'fields' => [
                'crop_id' => 'ফসল',
                'name_bn' => 'জাতের নাম (বাংলা)',
                'name_en' => 'জাতের নাম (ইংরেজি)',
                'short_code' => 'ছোট কোড',
                'duration_days' => 'জীবনকাল (দিন)',
                'seasons' => 'কোন মৌসুমে হয়',
                'notes' => 'নোট',
                'sort' => 'ক্রম',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'seasons' => ['rabi' => 'রবি', 'kharif1' => 'খরিফ-১', 'kharif2' => 'খরিফ-২'],
                'status' => ['active' => 'চালু', 'archived' => 'আর্কাইভ'],
            ],
            'help' => [
                'name_bn' => 'বাংলা সংখ্যায় লিখুন, যেমন ব্রি ধান ২৮। খোঁজার সময় ইংরেজি সংখ্যাতেও পাওয়া যায়।',
                'short_code' => 'বীজের প্যাকেটে যেমন লেখা থাকে, যেমন BRRI dhan28।',
                'duration_days' => 'বীজ বোনা বা চারা রোপণ থেকে ফসল তোলা পর্যন্ত কত দিন।',
            ],
        ],
        'en' => [
            'title' => 'Varieties',
            'singular' => 'Variety',
            'fields' => [
                'crop_id' => 'Crop',
                'name_bn' => 'Variety name (Bangla)',
                'name_en' => 'Variety name (English)',
                'short_code' => 'Short code',
                'duration_days' => 'Days to harvest',
                'seasons' => 'Seasons grown',
                'notes' => 'Notes',
                'sort' => 'Sort order',
                'status' => 'Status',
            ],
            'options' => [
                'seasons' => ['rabi' => 'Rabi', 'kharif1' => 'Kharif-1', 'kharif2' => 'Kharif-2'],
                'status' => ['active' => 'Active', 'archived' => 'Archived'],
            ],
            'help' => [
                'name_bn' => 'Write the Bangla name with Bangla digits, for example ব্রি ধান ২৮. Search finds it with English digits too.',
                'short_code' => 'As written on the seed bag, for example BRRI dhan28.',
                'duration_days' => 'Days from sowing or transplanting to harvest.',
            ],
        ],
    ],

    // Two valid records for the generated test (crop_id is filled in by the test).
    'examples' => [
        ['name_bn' => 'ব্রি ধান ২৮', 'name_en' => 'BRRI dhan28', 'short_code' => 'BRRI dhan28', 'duration_days' => 140, 'seasons' => ['rabi'], 'sort' => 10],
        ['name_bn' => 'ব্রি ধান ২৯', 'name_en' => 'BRRI dhan29', 'short_code' => 'BRRI dhan29', 'duration_days' => 160, 'seasons' => ['rabi'], 'sort' => 20],
    ],
];
