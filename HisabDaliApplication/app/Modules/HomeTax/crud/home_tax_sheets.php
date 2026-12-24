<?php

// M52.06 Lists for the income tax return of a person, one row per income year. Pages /panel/home_tax.
// Generated with: php artisan hisab:crud home_tax_sheets. Changed by hand after that (batch 32; keep when regenerating): every figure and word is
// encrypted in data_enc, Support\TaxSheets is the only writer, and the form is one page for each list (income, costs of living, assets and debts).

return [
    'model' => 'HomeTaxSheet',
    'table' => 'home_tax_sheets',
    'route' => 'home_tax',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M52.06',
    'permission' => 'home.personal.tax',
    'menu' => false,
    'order_by' => ['year_start' => 'desc'],

    'fields' => [
        'year_start' => ['type' => 'plan_date', 'required' => true, 'unique' => true, 'help' => true],
        // Kept inside data_enc, not as a column (changed by hand).
        'words' => ['type' => 'longtext', 'max' => 1000, 'searchable' => true, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'আয়কর রিটার্নের তালিকা', 'singular' => 'আয়বর্ষ',
            'fields' => ['year_start' => 'আয়বর্ষ শুরু', 'words' => 'নিজের জন্য কথা'],
            'help' => ['year_start' => 'আয়বর্ষ ১ জুলাই থেকে ৩০ জুন।'],
        ],
        'en' => [
            'title' => 'Lists for the income tax return', 'singular' => 'Income year',
            'fields' => ['year_start' => 'Income year begins', 'words' => 'Words for yourself'],
            'help' => ['year_start' => 'An income year runs from 1 July to 30 June.'],
        ],
    ],

    'examples' => [
        ['year_start' => '2026-07-01', 'words' => 'বেতনের সনদ অফিস থেকে নিতে হবে'],
        ['year_start' => '2025-07-01', 'words' => 'কাগজ উপদেষ্টার কাছে'],
    ],
];
