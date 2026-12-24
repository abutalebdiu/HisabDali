<?php

// M48.05 Funds a mosque keeps apart (funds). Pages /panel/funds.
// Generated with: php artisan hisab:crud funds. Changed by hand after that (batch 30; keep when regenerating): Support\FundBook is the only
// writer, what a fund holds is read from the ledger (Support\Funds), one fund with its entries, moving money between funds (Support\FundMoves),
// closed funds, order, putting away, the report (Support\FundReport), module:M48 or M50 (batch 31: the reserve fund of a building, kind reserve, and its page Support\ReserveFund)
// or M51 (batch 32: money given for one purpose, kind purpose, with what_for, donor and until_on; the statement of a fund, Support\FundStatement).

return [
    'model' => 'Fund',
    'table' => 'funds',
    'route' => 'funds',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M48.05',
    'permission' => 'community.mosque.fund',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true, 'help' => true],
        'kind' => ['type' => 'select', 'options' => ['building', 'zakat', 'orphan', 'reserve', 'purpose', 'other'], 'required' => true, 'default' => 'other'],
        'target' => ['type' => 'money', 'help' => true],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ফান্ড', 'singular' => 'ফান্ড',
            'fields' => ['name' => 'ফান্ডের নাম', 'kind' => 'কীসের ফান্ড', 'target' => 'কত টাকা দরকার', 'note' => 'আর কিছু লেখার থাকলে'],
            'options' => ['kind' => ['building' => 'নির্মাণ', 'zakat' => 'যাকাত', 'orphan' => 'এতিম', 'reserve' => 'রিজার্ভ ফান্ড', 'purpose' => 'নির্দিষ্ট কাজের জন্য দেওয়া টাকা', 'other' => 'অন্য']],
            'help' => ['name' => 'যেমন: মিনার নির্মাণ', 'target' => 'ঠিক করা না থাকলে খালি রাখুন।'],
        ],
        'en' => [
            'title' => 'Funds', 'singular' => 'Fund',
            'fields' => ['name' => 'Name of the fund', 'kind' => 'What it is for', 'target' => 'How much is needed', 'note' => 'Anything else'],
            'options' => ['kind' => ['building' => 'Building', 'zakat' => 'Zakat', 'orphan' => 'Orphans', 'reserve' => 'Reserve fund', 'purpose' => 'Money given for one purpose', 'other' => 'Other']],
            'help' => ['name' => 'For example: building the minaret', 'target' => 'Leave it empty when nothing was set.'],
        ],
    ],

    'examples' => [
        ['name' => 'নির্মাণ', 'kind' => 'building'],
        ['name' => 'যাকাত', 'kind' => 'zakat'],
    ],
];
