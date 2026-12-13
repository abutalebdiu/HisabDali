<?php

// M04.04 Income and expense headings (খাত) of one business (SRS R1 Part 2a
// M04.04). Business panel. A heading is an `accounts` row with
// is_category = true (the shared App\Models\Account of M13.01).
// Generated with: php artisan hisab:crud heads. Hand-added after generating
// (keep when regenerating): the list shows the template headings and the
// business's own; a new heading gets the next free code in its range
// (expense 5300–5899, income 4100–4899) under a row lock on the business
// (BR-M04.04-01, MSG-M04.04-03); same name and type refused
// (MSG-M04.04-04); template and system headings are never renamed or
// archived (FR-M04.04-03, MSG-M04.04-02) but a template heading that is not
// a system one can be hidden from pickers; own headings are archived, never
// deleted (FR-M04.04-04). The page also lists the activity types of the
// modules the business has on (FR-M04.04-01).

return [
    'model' => 'Account',
    'shared_model' => true,
    'table' => 'accounts',
    'route' => 'heads',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M04.04',
    'permission' => 'core.ledger.expense',
    'order_by' => ['code' => 'asc'],

    'fields' => [
        'account_type' => ['type' => 'select', 'required' => true, 'options' => ['expense', 'income'], 'default' => 'expense', 'editable' => false, 'help' => true],
        'name_bn' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true, 'help' => true],
        'name_en' => ['type' => 'text', 'min' => 2, 'max' => 80, 'searchable' => true, 'help' => true],
        'code' => ['type' => 'code', 'max' => 10, 'form' => false, 'searchable' => true],
        'status' => ['type' => 'select', 'options' => ['active', 'archived'], 'form' => false, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'আয় ও খরচের খাত',
            'singular' => 'খাত',
            'fields' => ['account_type' => 'আয় না খরচ', 'name_bn' => 'খাতের নাম', 'name_en' => 'ইংরেজি নাম', 'code' => 'কোড', 'status' => 'অবস্থা'],
            'options' => [
                'account_type' => ['expense' => 'খরচ', 'income' => 'আয়'],
                'status' => ['active' => 'চালু', 'archived' => 'আর্কাইভ'],
            ],
            'help' => [
                'account_type' => 'টাকা আসার খাত হলে আয়, যাওয়ার খাত হলে খরচ।',
                'name_bn' => 'যেমন পাহারাদার খরচ। ২ থেকে ৮০ অক্ষর।',
                'name_en' => 'খালি রাখলে বাংলা নামই থাকবে।',
            ],
        ],
        'en' => [
            'title' => 'Income and expense headings',
            'singular' => 'Heading',
            'fields' => ['account_type' => 'Income or expense', 'name_bn' => 'Heading name', 'name_en' => 'English name', 'code' => 'Code', 'status' => 'Status'],
            'options' => [
                'account_type' => ['expense' => 'Expense', 'income' => 'Income'],
                'status' => ['active' => 'Active', 'archived' => 'Archived'],
            ],
            'help' => [
                'account_type' => 'Income if money comes in under it, expense if money goes out.',
                'name_bn' => 'For example night guard. 2 to 80 characters.',
                'name_en' => 'Leave empty to use the Bangla name.',
            ],
        ],
    ],

    'examples' => [
        ['account_type' => 'expense', 'name_bn' => 'পাহারাদার খরচ', 'name_en' => 'Night guard'],
        ['account_type' => 'income', 'name_bn' => 'খড় বিক্রি', 'name_en' => 'Straw sales'],
    ],

    'menu' => false,
];
