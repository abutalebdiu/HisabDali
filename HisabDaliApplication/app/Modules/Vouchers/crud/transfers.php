<?php

// M13.08 Transfers (টাকা স্থানান্তর) between the business's own payment
// accounts, with a charge (SRS R1 Part 4b M13.08, pages PG-A49, PG-W17).
// Generated with: php artisan hisab:crud transfers. Hand-added after
// generating (keep when regenerating): a transfer is an account_transfer
// voucher made by Vouchers::create (lines: account = to, payment = from,
// charge on 5220 paid from an account); no edit or delete, the detail and
// reverse are the voucher pages (M13.12); the form shows the from
// account's balance and the below-zero warning (MSG-M13.12-07) and a hint
// that money for the owner's other business goes through owner money
// (MSG-M13.08-14).

return [
    'model' => 'Voucher',
    'table' => 'vouchers',
    'route' => 'transfers',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M13.08',
    'permission' => 'core.ledger.transfer',
    'order_by' => ['voucher_date' => 'desc'],

    'fields' => [
        'voucher_date' => ['type' => 'date', 'required' => true],
        'from_account_id' => ['type' => 'relation', 'model' => 'Account', 'table' => 'accounts', 'required' => true],
        'to_account_id' => ['type' => 'relation', 'model' => 'Account', 'table' => 'accounts', 'required' => true],
        'amount' => ['type' => 'money', 'required' => true],
        'charge_amount' => ['type' => 'money', 'list' => false, 'help' => true],
        'charge_paid_from_account_id' => ['type' => 'relation', 'model' => 'Account', 'table' => 'accounts', 'list' => false],
        'number' => ['type' => 'code', 'max' => 30, 'form' => false, 'searchable' => true],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'টাকা স্থানান্তর',
            'singular' => 'টাকা স্থানান্তর',
            'fields' => [
                'voucher_date' => 'তারিখ',
                'from_account_id' => 'কোথা থেকে',
                'to_account_id' => 'কোথায়',
                'amount' => 'কত টাকা',
                'charge_amount' => 'চার্জ',
                'charge_paid_from_account_id' => 'চার্জ কোথা থেকে কাটা হলো',
                'number' => 'নম্বর',
                'notes' => 'নোট',
            ],
            'help' => [
                'charge_amount' => 'চার্জ খরচ হিসেবে "ব্যাংক ও মোবাইল চার্জ" খাতে যাবে',
            ],
        ],
        'en' => [
            'title' => 'Transfers',
            'singular' => 'Transfer',
            'fields' => [
                'voucher_date' => 'Date',
                'from_account_id' => 'From',
                'to_account_id' => 'To',
                'amount' => 'Amount',
                'charge_amount' => 'Charge',
                'charge_paid_from_account_id' => 'Charge paid from',
                'number' => 'Number',
                'notes' => 'Note',
            ],
            'help' => [
                'charge_amount' => 'The charge goes to the expense heading "Bank and mobile charges"',
            ],
        ],
    ],

    'examples' => [
        ['voucher_date' => '2026-12-10', 'amount' => '2000.00', 'charge_amount' => '37.00', 'notes' => 'এজেন্টের কাছে ক্যাশ আউট'],
        ['voucher_date' => '2026-12-11', 'amount' => '5000.00', 'notes' => 'ক্যাশ ব্যাংকে জমা'],
    ],

    'menu' => false,
];
