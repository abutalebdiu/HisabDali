<?php

// M12.03 Sales returns (বিক্রি ফেরত) of one business (SRS R1 Part 4b M12.03;
// pages /panel/sale-returns). Business panel, trade area.
// Generated with: php artisan hisab:crud sale_returns. Hand-added after
// generating (do not run with --force, the model is the shared
// App\Models\Voucher): a return is a voucher of type "sale_return" against
// one posted sale (ref_voucher_id), one line per sale line (ref_line_id),
// never more than sold minus returned; the goods come back into stock at
// the cost they left with; the value is refunded or comes off the buyer's
// due; no edit, only reverse.

return [
    'model' => 'Voucher',
    'shared_model' => true,
    'table' => 'vouchers',
    'route' => 'sale_returns',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M12.03',
    'permission' => 'core.sales.sale_return',
    'order_by' => ['voucher_date' => 'desc'],

    'fields' => [
        'ref_voucher_id' => ['type' => 'relation', 'model' => 'Voucher', 'table' => 'vouchers', 'label' => 'number', 'required' => true],
        'voucher_date' => ['type' => 'date', 'required' => true],
        'number' => ['type' => 'code', 'max' => 30, 'form' => false, 'searchable' => true],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বিক্রি ফেরত',
            'singular' => 'বিক্রি ফেরত',
            'fields' => [
                'ref_voucher_id' => 'কোন বিক্রির ফেরত',
                'voucher_date' => 'তারিখ',
                'number' => 'নম্বর',
                'notes' => 'নোট',
            ],
        ],
        'en' => [
            'title' => 'Sales returns',
            'singular' => 'Sales return',
            'fields' => [
                'ref_voucher_id' => 'Original sale',
                'voucher_date' => 'Date',
                'number' => 'Number',
                'notes' => 'Note',
            ],
        ],
    ],
    'examples' => [
        ['voucher_date' => '2026-12-11'],
        ['voucher_date' => '2026-12-12'],
    ],

    'menu' => false, // reached from a sale and from the sales list (reported to the lead)
];
