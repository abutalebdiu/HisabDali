<?php

// M11.02 Supplier payments (বিক্রেতাকে টাকা দেওয়া, quick entry "টাকা দিলাম")
// (SRS R1 Part 4a M11.02, page PG-A44, web PG-W14). Business panel.
// Generated with: php artisan hisab:crud supplier_payments (run as
// /tmp/w/gen.php), then hand-edited (keep when regenerating; never run with
// --force): a payment is a `supplier_payment` voucher of the shared voucher
// engine (App\Models\Voucher), not its own table; payment lines from money
// accounts (cash, bank, bKash, Nagad), an optional set-off against what the
// supplier owes the business (1100), the amount spread over the supplier's
// purchases that still have something due (oldest first, kept in
// vouchers.meta.allocations), the balance owed or the advance shown before
// saving; never edited, only reversed; print page.

return [
    'model' => 'Voucher',
    'shared_model' => true,
    'table' => 'vouchers',
    'route' => 'supplier_payments',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M11.02',
    'permission' => 'core.purchase.supplier_payment',
    'order_by' => ['voucher_date' => 'desc'],

    'fields' => [
        'number' => ['type' => 'code', 'max' => 30, 'required' => true, 'searchable' => true, 'form' => false],
        'voucher_date' => ['type' => 'date', 'required' => true],
        'amount' => ['type' => 'money', 'required' => true],
        'setoff_amount' => ['type' => 'money_or_zero', 'list' => false, 'help' => true],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
        'status' => ['type' => 'select', 'options' => ['posted', 'reversed'], 'form' => false, 'default' => 'posted'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বিক্রেতাকে টাকা দেওয়া',
            'singular' => 'টাকা দেওয়া',
            'fields' => [
                'number' => 'নম্বর',
                'voucher_date' => 'তারিখ',
                'amount' => 'টাকা',
                'setoff_amount' => 'ওর কাছে পাওনা থেকে কাটা',
                'notes' => 'নোট',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'status' => ['posted' => 'লেখা হয়েছে', 'reversed' => 'বাতিল'],
            ],
            'help' => [
                'setoff_amount' => 'বিক্রেতা আপনার কাছ থেকে বাকিতে কিছু নিয়ে থাকলে সেই পাওনা থেকে কাটা যায়।',
            ],
        ],
        'en' => [
            'title' => 'Supplier payments',
            'singular' => 'Supplier payment',
            'fields' => [
                'number' => 'Number',
                'voucher_date' => 'Date',
                'amount' => 'Amount',
                'setoff_amount' => 'Set off against what they owe',
                'notes' => 'Note',
                'status' => 'Status',
            ],
            'options' => [
                'status' => ['posted' => 'Posted', 'reversed' => 'Reversed'],
            ],
            'help' => [
                'setoff_amount' => 'If the supplier bought from you on credit, that can be taken off here.',
            ],
        ],
    ],

    // Sample rows for the generated test (SRS BR-M11.02-02, BR-M11.02-03).
    'examples' => [
        ['voucher_date' => '2026-12-20', 'amount' => '1550', 'notes' => 'বিকাশে'],
        ['voucher_date' => '2026-12-22', 'amount' => '500', 'notes' => 'আলুবীজের অগ্রিম'],
    ],

    'menu' => false, // PanelMenu links "টাকা দিলাম" (panel.supplier_payments.index); see the batch report
];
