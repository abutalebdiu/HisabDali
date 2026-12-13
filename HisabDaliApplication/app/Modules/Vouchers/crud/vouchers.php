<?php

// M13.12 All vouchers (সব লেনদেন) of one business (SRS R1 Part 4b M13.12,
// pages PG-A47, PG-W16). Business panel, accounts area.
// Generated with: php artisan hisab:crud vouchers. Hand-added after
// generating (keep when regenerating): the table and model are the shared
// voucher contract (database/migrations 240000/240100, app/Models/Voucher,
// VoucherLine); no add, edit or delete here: every type has its own form
// and only App\Modules\Vouchers\Support\Vouchers writes vouchers
// (FR-M13.12-01); the list filters by type, dates, party, account, status
// and number (FR-M13.12-19) with a totals strip when one type is chosen;
// the show page lists the lines by kind and the ledger entry (to holders of
// core.ledger.account.view, FR-M13.12-21); reverse with a reason
// (FR-M13.12-12, core.ledger.voucher.reverse; only the owner when the
// business asks for owner approval); a print page.

return [
    'model' => 'Voucher',
    'shared_model' => true,
    'table' => 'vouchers',
    'route' => 'vouchers',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M13.12',
    'permission' => 'core.ledger.voucher',
    'order_by' => ['voucher_date' => 'desc'],

    'fields' => [
        'number' => ['type' => 'code', 'max' => 30, 'form' => false, 'searchable' => true],
        'voucher_date' => ['type' => 'date', 'required' => true],
        'voucher_type' => ['type' => 'select', 'required' => true, 'options' => [
            'opening_balance', 'account_transfer', 'owner_money', 'inter_business', 'purchase', 'purchase_return',
            'supplier_payment', 'sale', 'sale_return', 'collection', 'expense', 'income', 'cash_count',
            'loan_received', 'loan_repayment', 'loan_given', 'loan_collected',
        ]],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false, 'searchable' => true],
        'status' => ['type' => 'select', 'options' => ['posted', 'reversed'], 'form' => false, 'default' => 'posted'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'সব লেনদেন',
            'singular' => 'লেনদেন',
            'fields' => [
                'number' => 'নম্বর',
                'voucher_date' => 'তারিখ',
                'voucher_type' => 'ধরন',
                'notes' => 'নোট',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'voucher_type' => [
                    'opening_balance' => 'শুরুর হিসাব', 'account_transfer' => 'টাকা স্থানান্তর', 'owner_money' => 'মালিকের টাকা',
                    'inter_business' => 'নিজের অন্য ব্যবসার সাথে', 'purchase' => 'কেনা', 'purchase_return' => 'কেনা ফেরত',
                    'supplier_payment' => 'বিক্রেতাকে টাকা দেওয়া', 'sale' => 'বিক্রি', 'sale_return' => 'বিক্রি ফেরত',
                    'collection' => 'টাকা আদায়', 'expense' => 'খরচ', 'income' => 'আয়', 'cash_count' => 'টাকা গোনা',
                    'loan_received' => 'ঋণ নেওয়া', 'loan_repayment' => 'ঋণ শোধ', 'loan_given' => 'ঋণ দেওয়া', 'loan_collected' => 'ঋণ আদায়',
                ],
                'status' => ['posted' => 'চালু', 'reversed' => 'বাতিল'],
            ],
        ],
        'en' => [
            'title' => 'All entries',
            'singular' => 'Entry',
            'fields' => [
                'number' => 'Number',
                'voucher_date' => 'Date',
                'voucher_type' => 'Type',
                'notes' => 'Note',
                'status' => 'Status',
            ],
            'options' => [
                'voucher_type' => [
                    'opening_balance' => 'Opening balance', 'account_transfer' => 'Transfer', 'owner_money' => 'Owner money',
                    'inter_business' => 'Own other business', 'purchase' => 'Purchase', 'purchase_return' => 'Purchase return',
                    'supplier_payment' => 'Supplier payment', 'sale' => 'Sale', 'sale_return' => 'Sale return',
                    'collection' => 'Collection', 'expense' => 'Expense', 'income' => 'Income', 'cash_count' => 'Cash count',
                    'loan_received' => 'Loan received', 'loan_repayment' => 'Loan repayment', 'loan_given' => 'Loan given', 'loan_collected' => 'Loan collected',
                ],
                'status' => ['posted' => 'Posted', 'reversed' => 'Reversed'],
            ],
        ],
    ],

    'examples' => [
        ['voucher_date' => '2026-12-10', 'voucher_type' => 'account_transfer', 'notes' => 'ক্যাশ ব্যাংকে জমা'],
        ['voucher_date' => '2026-12-11', 'voucher_type' => 'owner_money', 'notes' => 'নিজের সঞ্চয় থেকে'],
    ],

    'menu' => false, // PanelMenu links it in the accounts group (SHARED CHANGES)
];
