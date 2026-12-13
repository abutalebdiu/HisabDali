<?php

// M13.03 Expense vouchers (SRS R1 Part 4b M13.03, PG-A46 / PG-W15). Business panel.
// Generated with: php artisan hisab:crud expenses (by php /tmp/w/gen.php in the
// build box). Hand-added after generating (keep when regenerating): the rows
// are vouchers of type expense (app/Models/Voucher, the universal voucher of
// M13.12) made only through App\Modules\Vouchers\Support\Vouchers::create;
// 1–20 category lines and 0–3 payment lines; what is left unpaid is a due
// with a party (FR-M13.03-04); optional crop cycle, asset and activity tags;
// list filters and totals by category (FR-M13.03-15); no edit and no delete,
// a voucher is reversed with a reason (FR-M13.03-13).

return [
    'model' => 'Voucher',
    'shared_model' => true,
    'table' => 'vouchers',
    'route' => 'expenses',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M13.03',
    'permission' => 'core.ledger.expense',
    'order_by' => ['voucher_date' => 'desc'],

    'fields' => [
        'voucher_date' => ['type' => 'date', 'required' => true, 'editable' => false],
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'editable' => false],
        'operation_id' => ['type' => 'relation', 'model' => 'Operation', 'table' => 'operations', 'editable' => false, 'list' => false],
        'asset_id' => ['type' => 'relation', 'model' => 'Asset', 'table' => 'assets', 'editable' => false, 'list' => false],
        'notes' => ['type' => 'text', 'max' => 500, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'খরচ',
            'singular' => 'খরচ',
            'fields' => ['voucher_date' => 'তারিখ', 'party_id' => 'কার সাথে', 'operation_id' => 'কোন ফসলের চক্র', 'asset_id' => 'কোন জমি, যন্ত্র বা গুদাম', 'notes' => 'মন্তব্য'],
        ],
        'en' => [
            'title' => 'Expenses',
            'singular' => 'Expense',
            'fields' => ['voucher_date' => 'Date', 'party_id' => 'With whom', 'operation_id' => 'Crop cycle', 'asset_id' => 'Plot, machine or store', 'notes' => 'Note'],
        ],
    ],

    'examples' => [
        ['voucher_date' => '2026-12-09', 'notes' => 'সেচের পানি, মজিদের পাম্প'],
        ['voucher_date' => '2026-12-12', 'notes' => 'পাওয়ার টিলারের ডিজেল'],
    ],

    'menu' => false, // PanelMenu "খরচ" links here (SHARED CHANGES)
];
