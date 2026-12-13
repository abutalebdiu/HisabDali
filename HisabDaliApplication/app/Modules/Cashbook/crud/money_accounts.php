<?php

// M13.02 Payment accounts: cash boxes, banks, bKash and Nagad (SRS R1 Part 4b
// M13.02, PG-A48 / PG-W17 "টাকার অ্যাকাউন্ট"). Business panel.
// Generated with: php artisan hisab:crud money_accounts (by php /tmp/w/gen.php in
// the build box). Hand-added after generating (keep when regenerating): the
// rows are accounts of the chart (app/Models/Account, made by
// App\Modules\Ledger\Support\OwnAccounts in the kind's code range,
// BR-M13.02-01); balances come from the ledger; the account or wallet number
// is kept encrypted with only its last 4 digits shown (FR-M13.02-03); archive
// needs a zero balance and never applies to 1010 (FR-M13.02-04); no delete.

return [
    'model' => 'Account',
    'shared_model' => true,
    'table' => 'accounts',
    'route' => 'money_accounts',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M13.02',
    'permission' => 'core.ledger.payment_account',
    'order_by' => ['code' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'required' => true, 'options' => ['cash', 'bank', 'mobile_wallet'], 'default' => 'cash', 'editable' => false],
        'name_bn' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 80, 'searchable' => true],
        'number' => ['type' => 'text', 'max' => 20, 'list' => false],
        'code' => ['type' => 'code', 'max' => 10, 'form' => false, 'searchable' => true],
        'status' => ['type' => 'select', 'options' => ['active', 'archived'], 'form' => false, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'টাকার অ্যাকাউন্ট',
            'singular' => 'টাকার অ্যাকাউন্ট',
            'fields' => ['kind' => 'কী ধরনের', 'name_bn' => 'নাম', 'name_en' => 'ইংরেজি নাম', 'number' => 'অ্যাকাউন্ট বা ওয়ালেট নম্বর', 'code' => 'কোড', 'status' => 'অবস্থা'],
            'options' => [
                'kind' => ['cash' => 'ক্যাশ বাক্স', 'bank' => 'ব্যাংক', 'mobile_wallet' => 'মোবাইল ওয়ালেট'],
                'status' => ['active' => 'চালু', 'archived' => 'বন্ধ'],
            ],
        ],
        'en' => [
            'title' => 'Money accounts',
            'singular' => 'Money account',
            'fields' => ['kind' => 'Kind', 'name_bn' => 'Name', 'name_en' => 'English name', 'number' => 'Account or wallet number', 'code' => 'Code', 'status' => 'Status'],
            'options' => [
                'kind' => ['cash' => 'Cash box', 'bank' => 'Bank', 'mobile_wallet' => 'Mobile wallet'],
                'status' => ['active' => 'Active', 'archived' => 'Archived'],
            ],
        ],
    ],

    // SRS AC-M13.02-01: রহিম adds "ব্যাংক হিসাব (সঞ্চয়)", number ending 4521 → code 1021.
    'examples' => [
        ['kind' => 'bank', 'name_bn' => 'ব্যাংক হিসাব (সঞ্চয়)', 'name_en' => 'Savings account', 'number' => '0012004521'],
        ['kind' => 'cash', 'name_bn' => 'ক্যাশ বাক্স ২', 'name_en' => 'Cash box 2', 'number' => null],
    ],

    'menu' => false, // PanelMenu "ক্যাশ ও ব্যাংক" links here (SHARED CHANGES)
];
