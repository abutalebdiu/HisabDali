<?php

// M12.01 Sales (বিক্রি) of one business (SRS R1 Part 4b M12.01, M12.05
// discount; pages /panel/sales). Business panel, trade area.
// Generated with: php artisan hisab:crud sales. Hand-added after generating
// (keep when regenerating; do not run with --force, the model is the shared
// App\Models\Voucher of the voucher engine, M13.12): a sale is a voucher of
// type "sale" made through App\Modules\Vouchers\Support\Vouchers::create;
// item lines with unit (মণ with kg per মণ), store, rate and a discount per
// line or on the whole bill (M12.05, capped by the owner's per-role limit);
// payment lines from money accounts; selling costs (charges); buyer picked,
// added on the spot, or none for a fully paid cash sale; no edit or delete,
// only reverse; memo (M12.04) printable and shared by a signed link.

return [
    'model' => 'Voucher',
    'shared_model' => true,
    'table' => 'vouchers',
    'route' => 'sales',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M12.01',
    'permission' => 'core.sales.sale',
    'order_by' => ['voucher_date' => 'desc'],

    'fields' => [
        'voucher_date' => ['type' => 'date', 'required' => true],
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'label' => 'name'],
        'number' => ['type' => 'code', 'max' => 30, 'form' => false, 'searchable' => true],
        'discount_paisa' => ['type' => 'money_or_zero', 'list' => false],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বিক্রি',
            'singular' => 'বিক্রি',
            'fields' => [
                'voucher_date' => 'তারিখ',
                'party_id' => 'ক্রেতা',
                'number' => 'নম্বর',
                'discount_paisa' => 'ছাড়',
                'notes' => 'নোট',
            ],
        ],
        'en' => [
            'title' => 'Sales',
            'singular' => 'Sale',
            'fields' => [
                'voucher_date' => 'Date',
                'party_id' => 'Buyer',
                'number' => 'Number',
                'discount_paisa' => 'Discount',
                'notes' => 'Note',
            ],
        ],
    ],
    'examples' => [
        ['voucher_date' => '2026-12-09', 'discount_paisa' => '0'],
        ['voucher_date' => '2026-12-10', 'discount_paisa' => '100'],
    ],

    'menu' => false, // PanelMenu links "বিক্রি" in the trade group (reported to the lead)
];
