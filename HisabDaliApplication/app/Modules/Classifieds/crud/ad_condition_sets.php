<?php

// M80.01 Sets of conditions (new, like new, good …) that a category of ads
// asks for (Plan 07 §4): goods, vehicles, property, only new, none.
// Generated with: php artisan hisab:crud ad_condition_sets. Hand-added after
// generating (keep when regenerating): the tabs, the lines of the list are
// checked (OptionLines), a condition in use stays, audit.

return [
    'model' => 'AdConditionSet',
    'table' => 'ad_condition_sets',
    'route' => 'ad_condition_sets',
    'area' => 'admin',
    'module' => 'M80.01',
    'permission' => 'admin.ad_setup',
    'menu' => false,
    'order_by' => ['name_bn' => 'asc'],

    'fields' => [
        'key' => ['type' => 'code', 'max' => 30, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'name_bn' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'choices' => ['type' => 'longtext', 'max' => 3000, 'help' => true, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'অবস্থার তালিকা',
            'singular' => 'অবস্থার তালিকা',
            'fields' => ['key' => 'কোড', 'name_bn' => 'নাম (বাংলা)', 'name_en' => 'নাম (ইংরেজি)', 'choices' => 'কী কী অবস্থা'],
            'help' => [
                'key' => 'ছোট হাতের ইংরেজি অক্ষর, সংখ্যা আর _ (যেমন goods)। পরে বদলানো যাবে না।',
                'choices' => 'প্রতি লাইনে একটা: কোড | বাংলা | English, যেমন: like_new | প্রায় নতুন | Like new। খালি রাখলে অবস্থা জানতে চাওয়া হবে না।',
            ],
        ],
        'en' => [
            'title' => 'Lists of conditions',
            'singular' => 'List of conditions',
            'fields' => ['key' => 'Code', 'name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)', 'choices' => 'The conditions'],
            'help' => [
                'key' => 'Lower-case English letters, digits and _ (for example goods). Cannot be changed later.',
                'choices' => 'One on each line: code | Bangla | English, for example: like_new | প্রায় নতুন | Like new. Empty: the form does not ask for a condition.',
            ],
        ],
    ],

    'examples' => [
        ['key' => 'books', 'name_bn' => 'বইয়ের অবস্থা', 'name_en' => 'Condition of books', 'choices' => "new | নতুন | New\nmarked | দাগ দেওয়া | Marked"],
        ['key' => 'plants', 'name_bn' => 'গাছের অবস্থা', 'name_en' => 'Condition of plants', 'choices' => "young | চারা | Young"],
    ],
];
