<?php

// M31.06 Field definitions (SRS R1 Part 2b M31.06, Part 1 §5.3
// "field_definitions", seed in Part 1 §5.5; admin page PG-D13). One extra
// field a type keeps in its JSONB column: label, data type and rules.
// Forms in every module draw these fields with <x-entity_types::custom-fields>
// and check them with App\Support\Fields\CustomFields.
// Generated with: php artisan hisab:crud field_definitions. Hand-added after
// generating (keep when regenerating): nested under a type
// (/admin/entity-types/{type}/fields), field_key never changes, the data
// type is locked once a record holds a value (FR-M31.06-03, MSG-M31.06-04),
// options are added or retired, never removed (FR-M31.06-04), the refused
// keys and labels (BR-M31.06-07), the business types a field applies to,
// a version number per field, retire and restore in place of delete,
// a reason on every change, the audit event and fields.version + 1.

return [
    'model' => 'FieldDefinition',
    'shared_model' => true,
    'table' => 'field_definitions',
    'route' => 'field_definitions',
    'area' => 'admin',
    'module' => 'M31.06',
    'permission' => 'admin.business_type',
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        // ^[a-z][a-z0-9_]{1,39}$; never renamed.
        'field_key' => ['type' => 'code', 'max' => 40, 'required' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'label_bn' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'label_en' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'help_bn' => ['type' => 'text', 'max' => 200, 'list' => false],
        'help_en' => ['type' => 'text', 'max' => 200, 'list' => false],
        'data_type' => ['type' => 'select', 'required' => true, 'options' => ['text', 'long_text', 'number', 'integer', 'date', 'select', 'multi_select', 'bool', 'unit'], 'help' => true],
        'module_key' => ['type' => 'code', 'max' => 10, 'required' => true, 'list' => false],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 999, 'required' => true, 'default' => 100],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বাড়তি ঘর',
            'singular' => 'ঘর',
            'fields' => [
                'field_key' => 'কোড',
                'label_bn' => 'লেবেল (বাংলা)',
                'label_en' => 'লেবেল (ইংরেজি)',
                'help_bn' => 'সাহায্য (বাংলা)',
                'help_en' => 'সাহায্য (ইংরেজি)',
                'data_type' => 'ধরন',
                'module_key' => 'মডিউল',
                'sort' => 'ক্রম',
            ],
            'options' => [
                'data_type' => [
                    'text' => 'লেখা', 'long_text' => 'বড় লেখা', 'number' => 'সংখ্যা (দশমিকসহ)', 'integer' => 'পূর্ণ সংখ্যা',
                    'date' => 'তারিখ', 'select' => 'একটি বাছাই', 'multi_select' => 'কয়েকটি বাছাই', 'bool' => 'হ্যাঁ / না', 'unit' => 'পরিমাণ ও একক',
                ],
            ],
            'help' => [
                'field_key' => 'ছোট হাতের ইংরেজি অক্ষর, অঙ্ক আর _ । পরে আর বদলানো যায় না।',
                'data_type' => 'তথ্য জমা হলে ধরন আর বদলানো যায় না।',
            ],
        ],
        'en' => [
            'title' => 'Extra fields',
            'singular' => 'Field',
            'fields' => [
                'field_key' => 'Code',
                'label_bn' => 'Label (Bangla)',
                'label_en' => 'Label (English)',
                'help_bn' => 'Help (Bangla)',
                'help_en' => 'Help (English)',
                'data_type' => 'Data type',
                'module_key' => 'Module',
                'sort' => 'Order',
            ],
            'options' => [
                'data_type' => [
                    'text' => 'Text', 'long_text' => 'Long text', 'number' => 'Number (decimals)', 'integer' => 'Whole number',
                    'date' => 'Date', 'select' => 'Pick one', 'multi_select' => 'Pick several', 'bool' => 'Yes / no', 'unit' => 'Quantity and unit',
                ],
            ],
            'help' => [
                'field_key' => 'Lower-case English letters, digits and _. It can never change later.',
                'data_type' => 'Once data is saved the type can no longer change.',
            ],
        ],
    ],

    'examples' => [
        ['field_key' => 'horsepower', 'label_bn' => 'হর্সপাওয়ার', 'label_en' => 'Horsepower', 'help_bn' => null, 'help_en' => null, 'data_type' => 'number', 'module_key' => 'M07', 'sort' => 40],
        ['field_key' => 'pump_size', 'label_bn' => 'পাম্পের মাপ (ইঞ্চি)', 'label_en' => 'Pump size (inch)', 'help_bn' => null, 'help_en' => null, 'data_type' => 'number', 'module_key' => 'M07', 'sort' => 60],
    ],
];
