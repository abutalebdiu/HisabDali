<?php

// M04.01 Crops (SRS R1 Part 2a M04.01, admin page PG-D08 "পণ্য ও ফসলের তালিকা").
// The platform's crop catalogue: every business picks its crops from here,
// and the farm modules (M05–M08, M06 crop cycle) point at these rows.
// Generated with: php artisan hisab:crud crops. Hand-added after generating
// (keep when regenerating): archive and restore in place of delete, varieties
// kept on the crop's own page (crud/crop_varieties.php), the default unit
// picked from units of the dimensions in config('hisabdali.crops.unit_dimensions'),
// the crop group filter on the list.

return [
    'model' => 'Crop',
    // Farm modules (plots, crop cycles, harvest) point at crops, so the model stays in app/Models.
    'shared_model' => true,
    'table' => 'crops',
    'route' => 'crops',
    'area' => 'admin',
    'module' => 'M04.01',
    'permission' => 'admin.master_data',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'name_bn' => 'asc'],

    'fields' => [
        // Catalogue key, never renamed (SRS catalog_key: ^[a-z][a-z0-9_]*$, up to 40). "rice" gets the rice season names.
        'key' => ['type' => 'code', 'max' => 40, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'name_bn' => ['type' => 'text', 'max' => 120, 'required' => true, 'unique' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true],
        'crop_group' => ['type' => 'select', 'required' => true, 'options' => ['rice', 'grain', 'vegetable', 'tuber', 'fruit', 'pulse', 'oilseed', 'spice', 'fibre', 'other'], 'default' => 'vegetable'],
        // kg by default (BR-M04.01-01); the business decides how it is shown (মণ).
        'default_unit_id' => ['type' => 'relation', 'model' => 'Unit', 'table' => 'units', 'required' => true, 'help' => true],
        // Seasons grown: the three main season keys (SRS attributes.seasons).
        'seasons' => ['type' => 'checkboxes', 'options' => ['rabi', 'kharif1', 'kharif2'], 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 32767, 'required' => true, 'default' => 0],
        'status' => ['type' => 'select', 'options' => ['active', 'archived'], 'form' => false, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ফসলের তালিকা',
            'singular' => 'ফসল',
            'fields' => [
                'key' => 'কোড',
                'name_bn' => 'নাম (বাংলা)',
                'name_en' => 'নাম (ইংরেজি)',
                'crop_group' => 'ফসলের ধরন',
                'default_unit_id' => 'মূল একক',
                'seasons' => 'কোন মৌসুমে হয়',
                'sort' => 'ক্রম',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'crop_group' => [
                    'rice' => 'ধান', 'grain' => 'দানাশস্য', 'vegetable' => 'সবজি', 'tuber' => 'কন্দাল ফসল', 'fruit' => 'ফল',
                    'pulse' => 'ডাল', 'oilseed' => 'তেলবীজ', 'spice' => 'মসলা', 'fibre' => 'আঁশ ফসল', 'other' => 'অন্যান্য',
                ],
                'seasons' => ['rabi' => 'রবি', 'kharif1' => 'খরিফ-১', 'kharif2' => 'খরিফ-২'],
                'status' => ['active' => 'চালু', 'archived' => 'আর্কাইভ'],
            ],
            'help' => [
                'key' => 'ছোট হাতের ইংরেজি অক্ষর, সংখ্যা আর _ (যেমন rice)। পরে বদলানো যাবে না।',
                'default_unit_id' => 'ফসলের হিসাব এই এককে থাকে, সাধারণত কেজি। ব্যবসা চাইলে মণে দেখে।',
                'seasons' => 'যে মৌসুমে এই ফসল চাষ হয়। ধানে নাম আসে বোরো, আউশ, আমন।',
            ],
        ],
        'en' => [
            'title' => 'Crop list',
            'singular' => 'Crop',
            'fields' => [
                'key' => 'Code',
                'name_bn' => 'Name (Bangla)',
                'name_en' => 'Name (English)',
                'crop_group' => 'Crop group',
                'default_unit_id' => 'Base unit',
                'seasons' => 'Seasons grown',
                'sort' => 'Sort order',
                'status' => 'Status',
            ],
            'options' => [
                'crop_group' => [
                    'rice' => 'Rice', 'grain' => 'Grain', 'vegetable' => 'Vegetable', 'tuber' => 'Tuber crop', 'fruit' => 'Fruit',
                    'pulse' => 'Pulse', 'oilseed' => 'Oilseed', 'spice' => 'Spice', 'fibre' => 'Fibre crop', 'other' => 'Other',
                ],
                'seasons' => ['rabi' => 'Rabi', 'kharif1' => 'Kharif-1', 'kharif2' => 'Kharif-2'],
                'status' => ['active' => 'Active', 'archived' => 'Archived'],
            ],
            'help' => [
                'key' => 'Lower-case English letters, digits and _ (for example rice). Cannot be changed later.',
                'default_unit_id' => 'Quantities of this crop are kept in this unit, usually kg. A business may show them in maund.',
                'seasons' => 'Seasons in which this crop is grown. For rice the names become Boro, Aus and Aman.',
            ],
        ],
    ],

    // Two valid records for the generated test (default_unit_id is filled with kg in the test).
    'examples' => [
        ['key' => 'rice', 'name_bn' => 'ধান', 'name_en' => 'Rice', 'crop_group' => 'rice', 'seasons' => ['rabi', 'kharif1', 'kharif2'], 'sort' => 10],
        ['key' => 'jute', 'name_bn' => 'পাট', 'name_en' => 'Jute', 'crop_group' => 'fibre', 'seasons' => ['kharif1'], 'sort' => 90],
    ],
];
