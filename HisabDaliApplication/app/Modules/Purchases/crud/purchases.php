<?php

// M11.01 / M11.03 / M11.04 Purchases (কেনা) of one business (SRS R1 Part 4a
// M11, pages PG-A43, PG-A45, PG-A47, web PG-W14). Business panel.
// Generated with: php artisan hisab:crud purchases (run as /tmp/w/gen.php),
// then hand-edited (keep when regenerating; never run with --force):
// a purchase is a `purchase` voucher of the shared voucher engine
// (App\Models\Voucher, App\Modules\Vouchers\Support\Vouchers), not its own
// table; the form has item lines (item, store, quantity in a unit, price per
// unit, batch and expiry), charges (van fare ..., add to cost), a fixed-asset
// line, a discount and payment lines from money accounts; the supplier is
// picked or added quickly and gets the role "supplier"; a purchase is never
// edited, only reversed or corrected ("ঠিক করুন"); returns (M11.03) are made
// from the purchase; print page; CSV export.

return [
    'model' => 'Voucher',
    'shared_model' => true,
    'table' => 'vouchers',
    'route' => 'purchases',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M11.01',
    'permission' => 'core.purchase.purchase',
    'order_by' => ['voucher_date' => 'desc'],

    'fields' => [
        'number' => ['type' => 'code', 'max' => 30, 'required' => true, 'searchable' => true, 'form' => false],
        'voucher_date' => ['type' => 'date', 'required' => true],
        'supplier_memo_no' => ['type' => 'text', 'max' => 40, 'list' => false, 'help' => true],
        'discount_total' => ['type' => 'money_or_zero', 'list' => false],
        'total' => ['type' => 'money_or_zero', 'form' => false],
        'paid' => ['type' => 'money_or_zero', 'form' => false],
        'due' => ['type' => 'money_or_zero', 'form' => false],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
        'status' => ['type' => 'select', 'options' => ['posted', 'reversed'], 'form' => false, 'default' => 'posted'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কেনা',
            'singular' => 'কেনা',
            'fields' => [
                'number' => 'নম্বর',
                'voucher_date' => 'তারিখ',
                'supplier_memo_no' => 'দোকানের মেমো নম্বর',
                'discount_total' => 'ছাড়',
                'total' => 'মোট',
                'paid' => 'দেওয়া',
                'due' => 'বাকি',
                'notes' => 'নোট',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'status' => ['posted' => 'লেখা হয়েছে', 'reversed' => 'বাতিল'],
            ],
            'help' => [
                'supplier_memo_no' => 'দোকান যে মেমো দিয়েছে তার নম্বর। একই নম্বর আবার এলে সতর্ক করা হবে।',
            ],
        ],
        'en' => [
            'title' => 'Purchases',
            'singular' => 'Purchase',
            'fields' => [
                'number' => 'Number',
                'voucher_date' => 'Date',
                'supplier_memo_no' => 'Supplier memo no.',
                'discount_total' => 'Discount',
                'total' => 'Total',
                'paid' => 'Paid',
                'due' => 'Due',
                'notes' => 'Note',
                'status' => 'Status',
            ],
            'options' => [
                'status' => ['posted' => 'Posted', 'reversed' => 'Reversed'],
            ],
            'help' => [
                'supplier_memo_no' => 'The number on the shop\'s memo. The same number again is warned about.',
            ],
        ],
    ],

    // Sample rows for the generated test (SRS BR-M11.01-02, BR-M11.01-04).
    'examples' => [
        ['voucher_date' => '2026-12-10', 'supplier_memo_no' => '471', 'notes' => 'বাজার থেকে সার'],
        ['voucher_date' => '2026-12-14', 'supplier_memo_no' => '502', 'notes' => 'ভ্যানে আনা'],
    ],

    'menu' => false, // PanelMenu links "কেনা" (panel.purchases.index) in the trade group; see the batch report
];
