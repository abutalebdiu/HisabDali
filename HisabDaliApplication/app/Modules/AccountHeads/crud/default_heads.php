<?php

// M04.04 / M04.06 Platform default headings (admin). The income and expense
// headings (খাত) every new business of a chart template gets, on top of
// the template's own accounts in App\Modules\Ledger\Support\ChartTemplates
// (SRS R1 Part 2a M04.06 "farm/accounts v2 adds 5250 ড্রোন স্প্রে খরচ").
// Generated with: php artisan hisab:crud default_heads. Hand-added after
// generating (keep when regenerating): the code must sit in the platform
// band of its type and outside the ranges kept for businesses
// (BR-M04.06-01, BR-M13.01-03) and may not be a template account code; the
// code and template never change after saving; retire and restore in place
// of delete; "চালু ব্যবসায় যোগ" adds the heading to every business of the
// template that does not have the code yet and changes nothing else
// (FR-M04.06-04). A rename reaches new businesses only (OI-44).

return [
    'model' => 'DefaultHead',
    'table' => 'default_heads',
    'route' => 'default_heads',
    'area' => 'admin',
    'module' => 'M04.04',
    'permission' => 'admin.master_data',
    'order_by' => ['template_key' => 'asc', 'code' => 'asc'],

    'fields' => [
        'template_key' => ['type' => 'select', 'required' => true, 'options' => ['farm', 'shop', 'service', 'general', 'home'], 'default' => 'farm', 'editable' => false, 'help' => true],
        'account_type' => ['type' => 'select', 'required' => true, 'options' => ['expense', 'income'], 'default' => 'expense', 'editable' => false],
        'code' => ['type' => 'code', 'max' => 4, 'required' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'name_bn' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 32767, 'required' => true, 'default' => 0],
        'status' => ['type' => 'select', 'options' => ['active', 'retired'], 'form' => false, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'খাতের ছাঁচ',
            'singular' => 'খাত',
            'fields' => ['template_key' => 'কোন ছাঁচ', 'account_type' => 'আয় না খরচ', 'code' => 'কোড', 'name_bn' => 'বাংলা নাম', 'name_en' => 'ইংরেজি নাম', 'sort' => 'ক্রম', 'status' => 'অবস্থা'],
            'options' => [
                'template_key' => ['farm' => 'কৃষি ও খামার', 'shop' => 'দোকান ও বেচাকেনা', 'service' => 'সেবা ব্যবসা', 'general' => 'সাধারণ', 'home' => 'ব্যক্তিগত ও পরিবার'],
                'account_type' => ['expense' => 'খরচ', 'income' => 'আয়'],
                'status' => ['active' => 'চালু', 'retired' => 'বাদ'],
            ],
            'help' => [
                'template_key' => 'এই ছাঁচের নতুন ব্যবসাগুলো খাতটি পাবে।',
                'code' => '৪ অঙ্ক। আয় ৪০০০–৪০৯৯, খরচ ৫০০০–৫২৯৯।',
            ],
        ],
        'en' => [
            'title' => 'Default headings',
            'singular' => 'Heading',
            'fields' => ['template_key' => 'Template', 'account_type' => 'Income or expense', 'code' => 'Code', 'name_bn' => 'Bangla name', 'name_en' => 'English name', 'sort' => 'Order', 'status' => 'Status'],
            'options' => [
                'template_key' => ['farm' => 'Farming', 'shop' => 'Shops and trade', 'service' => 'Services', 'general' => 'General', 'home' => 'Personal and family'],
                'account_type' => ['expense' => 'Expense', 'income' => 'Income'],
                'status' => ['active' => 'Active', 'retired' => 'Retired'],
            ],
            'help' => [
                'template_key' => 'New businesses of this template get the heading.',
                'code' => '4 digits. Income 4000–4099, expense 5000–5299.',
            ],
        ],
    ],

    'examples' => [
        ['template_key' => 'farm', 'account_type' => 'expense', 'code' => '5250', 'name_bn' => 'ড্রোন স্প্রে খরচ', 'name_en' => 'Drone spraying', 'sort' => 250],
        ['template_key' => 'shop', 'account_type' => 'income', 'code' => '4040', 'name_bn' => 'কমিশন আয়', 'name_en' => 'Commission income', 'sort' => 40],
    ],
];
