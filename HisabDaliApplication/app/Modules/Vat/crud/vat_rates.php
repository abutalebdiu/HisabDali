<?php

// M13.18 VAT (মূসক) rates of one business: standard, reduced, exempt and
// zero-rated rates that items and services take (pages /panel/vat-rates).
// Business panel, accounts area. Plan 01 §M13.18 note: rates live in a
// table, never in code, so a budget change is only a data change; the
// starting rows come from config('hisabdali.vat.default_rates') and must be
// checked by a VAT consultant against NBR rules (Plan G9) — defaults to confirm.
// Generated with: php /tmp/batch9/hisab-crud.php vat_rates (= php artisan hisab:crud vat_rates).
// Hand-added after generating (keep when regenerating): the kind fixes the
// percent (exempt and zero-rated are 0), the business default rate and the
// items using a rate refuse a delete, audit events, no "--force".

return [
    'model' => 'VatRate',
    'table' => 'vat_rates',
    'route' => 'vat_rates',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M13.18',
    'permission' => 'core.ledger.vat',
    'order_by' => ['kind' => 'asc', 'percent' => 'desc', 'name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 60, 'required' => true, 'unique' => true, 'searchable' => true],
        'kind' => ['type' => 'select', 'options' => ['standard', 'reduced', 'exempt', 'zero'], 'required' => true, 'default' => 'standard'],
        'percent' => ['type' => 'percent', 'required' => true, 'default' => 0, 'help' => true],
        'notes' => ['type' => 'text', 'max' => 200, 'list' => false],
        'active' => ['type' => 'boolean', 'default' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ভ্যাটের হার',
            'singular' => 'ভ্যাটের হার',
            'fields' => [
                'name' => 'হারের নাম',
                'kind' => 'ধরন',
                'percent' => 'হার (%)',
                'notes' => 'নোট (যেমন SRO নম্বর)',
                'active' => 'চালু',
            ],
            'options' => [
                'kind' => ['standard' => 'সাধারণ হার', 'reduced' => 'কম হার', 'exempt' => 'অব্যাহতি', 'zero' => 'শূন্য হার (রপ্তানি)'],
            ],
            'help' => [
                'percent' => 'অব্যাহতি ও শূন্য হারে ০ থাকে। হার যাচাই করে নিন: NBR-এর চলতি নিয়ম দেখুন।',
            ],
        ],
        'en' => [
            'title' => 'VAT rates',
            'singular' => 'VAT rate',
            'fields' => [
                'name' => 'Rate name',
                'kind' => 'Kind',
                'percent' => 'Rate (%)',
                'notes' => 'Note (e.g. SRO number)',
                'active' => 'Active',
            ],
            'options' => [
                'kind' => ['standard' => 'Standard rate', 'reduced' => 'Reduced rate', 'exempt' => 'Exempt', 'zero' => 'Zero-rated (export)'],
            ],
            'help' => [
                'percent' => 'Exempt and zero-rated stay at 0. Check the rate against the current NBR rules.',
            ],
        ],
    ],
    'examples' => [
        ['name' => 'সাধারণ ১৫%', 'kind' => 'standard', 'percent' => '15', 'notes' => '', 'active' => '1'],
        ['name' => 'কম হার ৫%', 'kind' => 'reduced', 'percent' => '5', 'notes' => 'SRO', 'active' => '1'],
    ],

    'menu' => false, // PanelMenu links "ভ্যাট (মূসক)" in the accounts group (wiring file D)
];
