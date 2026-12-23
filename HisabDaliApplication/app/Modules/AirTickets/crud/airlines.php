<?php

// M44.04 The airlines an agency sells tickets of (airlines): its own list,
// nothing in it at the start; names from a sample list can be put in with
// one press. Pages /panel/airlines. Business panel, module M44. Batch 27.
// Generated with: php artisan hisab:crud airlines. Hand-added after
// generating (keep when regenerating): the module:M44 gate, one permission
// for every write, the sample names, off instead of delete once a ticket
// was written.

return [
    'model' => 'Airline',
    'table' => 'airlines',
    'route' => 'airlines',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M44.04',
    'permission' => 'service.travel.ticket',
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true, 'unique' => true],
        'code' => ['type' => 'text', 'max' => 3, 'searchable' => true],
        'status' => ['type' => 'select', 'options' => ['active', 'archived'], 'required' => true, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'এয়ারলাইনের তালিকা',
            'singular' => 'এয়ারলাইন',
            'fields' => ['name' => 'নাম', 'code' => 'কোড', 'status' => 'অবস্থা'],
            'options' => ['status' => ['active' => 'চালু', 'archived' => 'বন্ধ']],
            'help' => ['code' => 'টিকিটে যে ২ অক্ষরের কোড থাকে। না জানলে খালি রাখুন।'],
        ],
        'en' => [
            'title' => 'Airlines',
            'singular' => 'Airline',
            'fields' => ['name' => 'Name', 'code' => 'Code', 'status' => 'Status'],
            'options' => ['status' => ['active' => 'Active', 'archived' => 'Off']],
            'help' => ['code' => 'The two signs on a ticket. Leave empty if you do not know them.'],
        ],
    ],
    'examples' => [
        ['name' => 'নমুনা এয়ারলাইন', 'code' => 'XX', 'status' => 'active'],
        ['name' => 'দ্বিতীয় নমুনা', 'code' => 'YY', 'status' => 'active'],
    ],

    'menu' => false, // linked from /panel/air_tickets
];
