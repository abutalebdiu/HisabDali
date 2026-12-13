<?php

// M07.02 Wage payment (SRS R1 Part 3b M07.02 "Wage payment"). Business panel.
// Generated with: php artisan hisab:crud wage_payments (by php /tmp/w/gen.php
// in the build box). Hand-added after generating (keep when regenerating):
// no edit and no delete (a payment is reversed with a reason, FR-M07.02-15),
// amount up to what is owed under a row lock (FR-M07.02-09), posting through
// Posting (wage_payment.v1), payments made with a sheet row are changed only
// through that row (MSG-M07.02-09).

return [
    'model' => 'WagePayment',
    'table' => 'labour_wage_payments',
    'route' => 'wage_payments',
    'area' => 'panel',
    'scope' => 'business',
    'permission' => 'agri.labor.wage',
    'module' => 'M07.02',
    'order_by' => ['paid_on' => 'desc'],

    'fields' => [
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'required' => true, 'editable' => false],
        'paid_on' => ['type' => 'date', 'required' => true, 'editable' => false],
        'amount' => ['type' => 'money', 'required' => true, 'editable' => false],
        'account_id' => ['type' => 'relation', 'model' => 'Account', 'table' => 'accounts', 'required' => true, 'editable' => false],
        'notes' => ['type' => 'text', 'max' => 500, 'list' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'মজুরি দেওয়া',
            'singular' => 'মজুরি দেওয়া',
            'fields' => ['party_id' => 'কাকে', 'paid_on' => 'তারিখ', 'amount' => 'কত টাকা', 'account_id' => 'কীভাবে দিলেন', 'notes' => 'নোট'],
        ],
        'en' => [
            'title' => 'Wage payments',
            'singular' => 'Wage payment',
            'fields' => ['party_id' => 'To whom', 'paid_on' => 'Date', 'amount' => 'Amount', 'account_id' => 'Paid from', 'notes' => 'Note'],
        ],
    ],

    'examples' => [
        ['paid_on' => '2026-12-10', 'amount' => '1500', 'notes' => 'বিকাশে'],
        ['paid_on' => '2026-12-11', 'amount' => '600', 'notes' => null],
    ],

    'menu' => false,
];
