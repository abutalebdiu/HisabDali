<?php

// M60.03 What was agreed with a company a feed shop buys from: a person of M10 (a supplier) with the terms.
// Generated with: php artisan hisab:crud company_terms. Changed by hand after that (batch 36; keep when regenerating): the
// company is party_id (unique in the business, chosen or a new name), Support\Companies is the only writer, what is owed comes out
// of the ledger, and pages are addressed by the company (/panel/company_dues/{party}).

return [
    'model' => 'CompanyTerm',
    'table' => 'company_terms',
    'route' => 'company_terms',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M60.03',
    'permission' => 'commerce.feed_shop.company',
    'menu' => false,
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'pays_in_days' => ['type' => 'integer', 'min' => 0, 'max' => 365],
        'credit_limit' => ['type' => 'money', 'list' => false],
        'officer' => ['type' => 'text', 'max' => 100, 'searchable' => true],
        'agreed' => ['type' => 'longtext', 'max' => 500, 'list' => false],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'কোম্পানির হিসাব', 'singular' => 'কোম্পানি', 'fields' => ['pays_in_days' => 'কেনার কত দিনের মধ্যে টাকা', 'credit_limit' => 'কত টাকা পর্যন্ত বাকি দেয়', 'officer' => 'কোম্পানির লোকের নাম', 'agreed' => 'কী কথা হয়েছে', 'note' => 'নোট']],
        'en' => ['title' => 'Accounts of companies', 'singular' => 'Company', 'fields' => ['pays_in_days' => 'Pay within how many days', 'credit_limit' => 'Gives credit up to', 'officer' => 'Officer of the company', 'agreed' => 'What was agreed', 'note' => 'Note']],
    ],

    'examples' => [
        ['pays_in_days' => 30, 'credit_limit' => 500000, 'officer' => 'নমুনা অফিসার', 'agreed' => 'মাস শেষে কমিশন'],
        ['pays_in_days' => 15, 'credit_limit' => 200000],
    ],
];
