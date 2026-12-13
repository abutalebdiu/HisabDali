<?php

// M13.01 Chart of accounts of one business (SRS R1 Part 2b M13.01, page
// PG-A71 / PG-W21 "হিসাবের খাতা"). Business panel.
// Generated with: php artisan hisab:crud accounts. Hand-added after
// generating (keep when regenerating): accounts are grouped the farmer way
// (BR-M13.01-02) with balances; the owner adds an own cash box, bank,
// wallet or heading and the code comes from its range (BR-M13.01-03);
// only own accounts are renamed; archive needs a zero balance and never
// applies to system accounts (BR-M13.01-04); the show page is the account
// statement (FR-M13.01-04, BR-M13.01-09). Template accounts come from
// App\Modules\Ledger\Support\ChartTemplates through BusinessBooks::setUp().

return [
    'model' => 'Account',
    // Every money module posts to these accounts through M13.11, so the model stays in app/Models.
    'shared_model' => true,
    'table' => 'accounts',
    'route' => 'accounts',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M13.01',
    'permission' => 'core.ledger.account',
    'order_by' => ['code' => 'asc'],

    'fields' => [
        // cash, bank, mobile_wallet, income or expense; decides type, subtype, parent and code range.
        'kind' => ['type' => 'select', 'required' => true, 'options' => ['cash', 'bank', 'mobile_wallet', 'income', 'expense'], 'default' => 'expense', 'editable' => false, 'help' => true],
        'name_bn' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'min' => 2, 'max' => 80, 'searchable' => true, 'help' => true],
        // Server-made from the range (BR-M13.01-03).
        'code' => ['type' => 'code', 'max' => 10, 'form' => false, 'searchable' => true],
        'status' => ['type' => 'select', 'options' => ['active', 'archived'], 'form' => false, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'হিসাবের খাতা',
            'singular' => 'খাতা',
            'fields' => [
                'kind' => 'কী ধরনের',
                'name_bn' => 'নাম',
                'name_en' => 'ইংরেজি নাম',
                'code' => 'কোড',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'kind' => ['cash' => 'আরেকটি ক্যাশ বাক্স', 'bank' => 'ব্যাংক হিসাব', 'mobile_wallet' => 'মোবাইল ওয়ালেট', 'income' => 'আয়ের খাত', 'expense' => 'খরচের খাত'],
                'status' => ['active' => 'চালু', 'archived' => 'বন্ধ'],
            ],
            'help' => [
                'kind' => 'কোথায় টাকা রাখেন, নাকি কোন খাতে আয় বা খরচ হয়।',
                'name_en' => 'খালি রাখলে বাংলা নামই থাকবে।',
            ],
        ],
        'en' => [
            'title' => 'Accounts',
            'singular' => 'Account',
            'fields' => [
                'kind' => 'Kind',
                'name_bn' => 'Name',
                'name_en' => 'English name',
                'code' => 'Code',
                'status' => 'Status',
            ],
            'options' => [
                'kind' => ['cash' => 'Another cash box', 'bank' => 'Bank account', 'mobile_wallet' => 'Mobile wallet', 'income' => 'Income heading', 'expense' => 'Expense heading'],
                'status' => ['active' => 'Active', 'archived' => 'Archived'],
            ],
            'help' => [
                'kind' => 'Where you keep money, or which heading income or spending goes to.',
                'name_en' => 'Leave empty to use the Bangla name.',
            ],
        ],
    ],

    // Sample rows for the generated test (SRS M04.04 example: রহিম adds "পাহারাদার খরচ", code 5300).
    'examples' => [
        ['kind' => 'expense', 'name_bn' => 'পাহারাদার খরচ', 'name_en' => 'Night guard'],
        ['kind' => 'bank', 'name_bn' => 'সোনালী ব্যাংক, সাভার', 'name_en' => 'Sonali Bank, Savar'],
    ],

    'menu' => false, // PanelMenu links "ক্যাশ ও ব্যাংক" here (see the lead's PanelMenu change)
];
