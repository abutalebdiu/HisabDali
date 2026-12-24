<?php

// M52.03 Savings and goals of a home (home_savings): a DPS, FDR, savings certificate or something a person saves for. Pages /panel/home_savings.
// Generated with: php artisan hisab:crud home_savings. Changed by hand after that (batch 32; keep when regenerating): Support\Savings is the only
// writer and makes the operation (type home_saving) beside the row; every sum, name and word goes encrypted into data_enc and has no column of
// its own (the search the generator wants is taken out again: an encrypted name cannot be searched); the days to pay in and the last day are schedules (Support\SavingDays); the page of one saving, paying in and cashing in are by hand.

return [
    'model' => 'HomeSaving',
    'table' => 'home_savings',
    'route' => 'home_savings',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M52.03',
    'permission' => 'home.personal.saving',
    'menu' => false,
    'order_by' => ['until_on' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['goal', 'dps', 'fdr', 'certificate', 'other'], 'required' => true, 'filter' => true],
        'name' => ['type' => 'text', 'min' => 2, 'max' => 120, 'required' => true, 'searchable' => true, 'help' => true],
        'place' => ['type' => 'text', 'max' => 120, 'list' => false],
        'number' => ['type' => 'text', 'max' => 60, 'list' => false, 'help' => true],
        'target' => ['type' => 'money', 'list' => false],
        'instalment' => ['type' => 'money', 'list' => false],
        'rate' => ['type' => 'text', 'max' => 40, 'list' => false, 'help' => true],
        'expected' => ['type' => 'money', 'list' => false, 'help' => true],
        'from_on' => ['type' => 'date', 'required' => true],
        'until_on' => ['type' => 'date'],
        'pay_freq' => ['type' => 'select', 'options' => ['weekly', 'monthly'], 'list' => false],
        'pay_from' => ['type' => 'date', 'list' => false, 'help' => true],
        'words' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'সঞ্চয় ও লক্ষ্য', 'singular' => 'সঞ্চয়',
            'fields' => ['kind' => 'কী ধরনের সঞ্চয়', 'name' => 'নিজের দেওয়া নাম', 'place' => 'কোন ব্যাংক বা ডাকঘর', 'number' => 'হিসাব বা সনদের নম্বর', 'target' => 'কত টাকা জমাতে চান', 'instalment' => 'প্রতি কিস্তি', 'rate' => 'মুনাফার হার (কাগজে যা লেখা)', 'expected' => 'মেয়াদ শেষে কত পাওয়ার কথা', 'from_on' => 'শুরু', 'until_on' => 'মেয়াদ শেষ বা যে দিনের মধ্যে চাই', 'pay_freq' => 'কত দিন পরপর জমা', 'pay_from' => 'পরের কিস্তির দিন', 'words' => 'মনে রাখার কথা'],
            'help' => ['name' => 'যেমন: হজের টাকা, মেয়ের বিয়ে, জমি কেনা, বেতন হিসাবের DPS', 'number' => 'লুকিয়ে রাখা হয়, পাতায় শুধু শেষ ৪ অক্ষর দেখা যায়।', 'rate' => 'হিসাব করার জন্য নয়, শুধু মনে রাখার জন্য।', 'expected' => 'ব্যাংকের কাগজে লেখা থাকলে।', 'pay_from' => 'এই দিন থেকে কিস্তির দিন মনে করিয়ে দেওয়া হবে।'],
            'options' => ['kind' => ['goal' => 'লক্ষ্য (হজ, বিয়ে, জমি ...)', 'dps' => 'DPS', 'fdr' => 'FDR', 'certificate' => 'সঞ্চয়পত্র', 'other' => 'অন্য সঞ্চয়'], 'pay_freq' => ['weekly' => 'প্রতি সপ্তাহে', 'monthly' => 'প্রতি মাসে']],
        ],
        'en' => [
            'title' => 'Savings and goals', 'singular' => 'Saving',
            'fields' => ['kind' => 'Kind of saving', 'name' => 'Your own name for it', 'place' => 'Bank or post office', 'number' => 'Number of the account or certificate', 'target' => 'Sum you want to save', 'instalment' => 'Each instalment', 'rate' => 'Rate of profit (as the paper says)', 'expected' => 'Expected at the end', 'from_on' => 'Start', 'until_on' => 'Ends on, or wanted by', 'pay_freq' => 'How often you pay in', 'pay_from' => 'Day of the next instalment', 'words' => 'Things to remember'],
            'help' => ['name' => 'For example: Money for Hajj, daughter\'s wedding, land, DPS of the salary account', 'number' => 'It is kept hidden; the page shows only the last 4 characters.', 'rate' => 'Only to remember it; nothing is worked out with it.', 'expected' => 'If the paper of the bank says it.', 'pay_from' => 'You are reminded of the instalments from this day on.'],
            'options' => ['kind' => ['goal' => 'Goal (Hajj, wedding, land ...)', 'dps' => 'DPS', 'fdr' => 'FDR', 'certificate' => 'Savings certificate', 'other' => 'Other savings'], 'pay_freq' => ['weekly' => 'Every week', 'monthly' => 'Every month']],
        ],
    ],

    'examples' => [
        ['kind' => 'goal', 'name' => 'হজের টাকা', 'target' => 600000, 'from_on' => '2026-07-01', 'until_on' => '2028-04-30'],
        ['kind' => 'dps', 'name' => 'বেতন হিসাবের DPS', 'instalment' => 2000, 'from_on' => '2025-01-05', 'until_on' => '2030-01-05', 'pay_freq' => 'monthly'],
    ],
];
