<?php

// M13.08 Opening balances of money accounts (শুরুর হিসাব) (SRS R1 Part 4b
// M13.08, pages PG-A50, PG-W21). Business panel, accounts area.
// Generated with: php artisan hisab:crud opening_balances. Hand-added after
// generating (keep when regenerating): one page with a row per active
// payment account (and an optional customer/supplier row) showing what the
// books already say on the chosen date ("হিসাবডালিতে আছে") and the real
// amount; only real − book is posted (BR-M13.08-04) as one opening_balance
// voucher balanced on 3030 (BR-M13.08-03); a row that matches posts
// nothing (MSG-M13.08-03), none at all saves nothing (MSG-M13.08-04); the
// book figures are checked again at save (book_changed, MSG-M13.08-09);
// the default date is the last day of last month (BR-M13.08-05). Party
// openings typed on the party form stay on the party row (Parties, BN-09),
// so the page lists them and does not post them again.

return [
    'model' => 'Voucher',
    'table' => 'vouchers',
    'route' => 'opening_balances',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M13.08',
    'permission' => 'core.ledger.opening',
    'order_by' => ['voucher_date' => 'desc'],

    'fields' => [
        'voucher_date' => ['type' => 'date', 'required' => true, 'help' => true],
        'account_id' => ['type' => 'relation', 'model' => 'Account', 'table' => 'accounts', 'required' => true],
        'actual_side' => ['type' => 'select', 'options' => ['debit', 'credit'], 'required' => true, 'default' => 'debit'],
        'actual_amount' => ['type' => 'money_or_zero', 'required' => true],
        'number' => ['type' => 'code', 'max' => 30, 'form' => false, 'searchable' => true],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'শুরুর হিসাব',
            'singular' => 'শুরুর হিসাব',
            'fields' => [
                'voucher_date' => 'কোন দিনের শেষের হিসাব',
                'account_id' => 'কোন খাত',
                'actual_side' => 'আছে না দেবো',
                'actual_amount' => 'আসলে কত',
                'number' => 'নম্বর',
                'notes' => 'নোট',
            ],
            'options' => [
                'actual_side' => ['debit' => 'আছে / পাবো', 'credit' => 'দেবো'],
            ],
            'help' => [
                'voucher_date' => 'যেদিন শেষে হাতে ও ব্যাংকে কত ছিল, সেই দিন।',
            ],
        ],
        'en' => [
            'title' => 'Opening balances',
            'singular' => 'Opening balance',
            'fields' => [
                'voucher_date' => 'Balances at the end of',
                'account_id' => 'Account',
                'actual_side' => 'Held or owed',
                'actual_amount' => 'Real amount',
                'number' => 'Number',
                'notes' => 'Note',
            ],
            'options' => [
                'actual_side' => ['debit' => 'Held / to receive', 'credit' => 'Owed'],
            ],
            'help' => [
                'voucher_date' => 'The day whose closing money you enter.',
            ],
        ],
    ],

    'examples' => [
        ['voucher_date' => '2026-11-30', 'actual_side' => 'debit', 'actual_amount' => '10000.00'],
        ['voucher_date' => '2026-11-30', 'actual_side' => 'debit', 'actual_amount' => '5000.00'],
    ],

    'menu' => false,
];
