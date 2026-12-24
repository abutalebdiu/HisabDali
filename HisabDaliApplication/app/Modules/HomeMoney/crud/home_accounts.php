<?php

// M52.05 "কোথায় কত টাকা": cash, banks and mobile wallets of a person or a family (/panel/home_accounts).
// Generated with: php artisan hisab:crud home_accounts (batch 32). Hand-added after generating (keep when
// regenerating): the rows are accounts of the chart (app/Models/Account), written by Cashbook\Support\MoneyAccounts
// only; one name instead of two; the number is kept encrypted, its last 4 digits shown; balances come from the
// ledger; put away and bring back instead of delete; what was in it at the start, "মিলিয়ে দেখুন" and moving
// money are pages written by hand.

return [
    'model' => 'Account',
    'shared_model' => true,
    'table' => 'accounts',
    'route' => 'home_accounts',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M52.05',
    'permission' => 'home.personal.money',
    'order_by' => ['code' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'required' => true, 'options' => ['cash', 'bank', 'mobile_wallet'], 'default' => 'bank', 'editable' => false],
        'name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true],
        'number' => ['type' => 'text', 'max' => 30, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কোথায় কত টাকা',
            'singular' => 'টাকার জায়গা',
            'fields' => ['kind' => 'কী ধরনের', 'name' => 'নাম', 'number' => 'নম্বর'],
            'options' => ['kind' => ['cash' => 'হাতের টাকা বা ক্যাশ', 'bank' => 'ব্যাংক', 'mobile_wallet' => 'মোবাইল ওয়ালেট']],
        ],
        'en' => [
            'title' => 'Where the money is',
            'singular' => 'Place for money',
            'fields' => ['kind' => 'Kind', 'name' => 'Name', 'number' => 'Number'],
            'options' => ['kind' => ['cash' => 'Cash', 'bank' => 'Bank', 'mobile_wallet' => 'Mobile wallet']],
        ],
    ],

    'examples' => [['kind' => 'mobile_wallet', 'name' => 'Rocket', 'number' => '1234'], ['kind' => 'bank', 'name' => 'Savings bank', 'number' => null]],
    'menu' => false, // PanelMenu has it
];
