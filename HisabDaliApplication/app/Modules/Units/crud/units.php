<?php

// M04.03 Units (SRS R1 Part 1 §5.3 "units", seed list in Part 1 "Units and conversions").
// Admin master data (PG-D09). Make the files with: php artisan hisab:crud units

return [
    'model' => 'Unit',
    // Used by other modules too, so the model stays in app/Models.
    'shared_model' => true,
    'table' => 'units',
    'route' => 'units',
    // Who uses it: 'panel' (business owner's panel) or 'admin' (HisabDali admin panel).
    'area' => 'admin',
    'module' => 'M04.03',
    'permission' => 'admin.master_data',
    'order_by' => ['dimension' => 'asc', 'sort' => 'asc', 'name_en' => 'asc'],

    'fields' => [
        // Stable code, never renamed (SRS: "kg", "maund", "decimal").
        'key' => ['type' => 'code', 'max' => 20, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'name_bn' => ['type' => 'text', 'max' => 30, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 30, 'required' => true, 'searchable' => true],
        'symbol_bn' => ['type' => 'text', 'max' => 10, 'required' => true, 'list' => false],
        'symbol_en' => ['type' => 'text', 'max' => 10, 'required' => true, 'list' => false],
        'dimension' => ['type' => 'select', 'required' => true, 'options' => ['mass', 'area', 'count', 'volume', 'time', 'labour', 'package']],
        // One base unit per dimension, none for package (checked in UnitRequest::after()).
        'is_base' => ['type' => 'boolean', 'help' => true],
        // smallint in the SRS.
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 32767, 'required' => true, 'default' => 0],
    ],

    'labels' => [
        'bn' => [
            'title' => 'একক',
            'singular' => 'একক',
            'fields' => [
                'key' => 'কোড',
                'name_bn' => 'নাম (বাংলা)',
                'name_en' => 'নাম (ইংরেজি)',
                'symbol_bn' => 'চিহ্ন (বাংলা)',
                'symbol_en' => 'চিহ্ন (ইংরেজি)',
                'dimension' => 'মাপের ধরন',
                'is_base' => 'মূল একক',
                'sort' => 'ক্রম',
            ],
            'options' => [
                'dimension' => [
                    'mass' => 'ওজন',
                    'area' => 'জমি / আয়তন',
                    'count' => 'গণনা',
                    'volume' => 'তরল',
                    'time' => 'সময়',
                    'labour' => 'শ্রম',
                    'package' => 'প্যাকেট / বস্তা',
                ],
            ],
            'help' => [
                'key' => 'ছোট হাতের ইংরেজি অক্ষর, সংখ্যা আর _ (যেমন kg, maund)। পরে বদলানো যাবে না।',
                'is_base' => 'প্রতিটি মাপের ধরনে একটাই মূল একক থাকে (যেমন ওজনে কেজি)। প্যাকেট / বস্তার মূল একক নেই।',
            ],
            'base_taken' => ':dimension-এর মূল একক আগেই আছে (:unit)',
            'package_no_base' => 'প্যাকেট / বস্তা ধরনের কোনো মূল একক হয় না',
        ],
        'en' => [
            'title' => 'Units',
            'singular' => 'Unit',
            'fields' => [
                'key' => 'Code',
                'name_bn' => 'Name (Bangla)',
                'name_en' => 'Name (English)',
                'symbol_bn' => 'Symbol (Bangla)',
                'symbol_en' => 'Symbol (English)',
                'dimension' => 'Dimension',
                'is_base' => 'Base unit',
                'sort' => 'Sort order',
            ],
            'options' => [
                'dimension' => [
                    'mass' => 'Weight',
                    'area' => 'Area',
                    'count' => 'Count',
                    'volume' => 'Volume',
                    'time' => 'Time',
                    'labour' => 'Labour',
                    'package' => 'Package',
                ],
            ],
            'help' => [
                'key' => 'Lower-case English letters, digits and _ (for example kg, maund). Cannot be changed later.',
                'is_base' => 'Each dimension has one base unit (for example kg for weight). Package has none.',
            ],
            'base_taken' => ':dimension already has a base unit (:unit)',
            'package_no_base' => 'A package unit cannot be a base unit',
        ],
    ],

    // Two valid records for the generated test.
    'examples' => [
        ['key' => 'kg', 'name_bn' => 'কেজি', 'name_en' => 'kg', 'symbol_bn' => 'কেজি', 'symbol_en' => 'kg', 'dimension' => 'mass', 'is_base' => true, 'sort' => 10],
        ['key' => 'maund', 'name_bn' => 'মণ', 'name_en' => 'maund', 'symbol_bn' => 'মণ', 'symbol_en' => 'md', 'dimension' => 'mass', 'is_base' => false, 'sort' => 20],
    ],
];
