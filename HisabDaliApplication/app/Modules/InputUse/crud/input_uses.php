<?php

// M06.03 Input use from stock (মজুদ থেকে যা দিলেন) of one business (SRS R1
// Part 4a M06.03; pages /panel/input-uses and the activity's input section).
// Business panel, farm area.
// Generated with: php artisan hisab:crud input_uses. Hand-added after
// generating (keep when regenerating): every row is an input_use voucher
// (prefix IU, rule input_use.v1) linked to one seedbed, sowing,
// transplanting, irrigation, fertilizer or pesticide activity
// (activities.input_voucher_id); the lines are made and replaced only from
// the activity (no add, edit or delete here); each line takes the item out
// of its store with consume_out at the moving average (lot-aware through
// Lots) and posts Dr the heading of the item's category with the cycle and
// plot / Cr the stock account; editing replaces the voucher, cancelling the
// activity reverses it (CropCycleHook).

return [
    'model' => 'Voucher',
    'table' => 'vouchers',
    'route' => 'input_uses',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M06.03',
    'permission' => 'agri.crop_cycle.activity',
    'order_by' => ['voucher_date' => 'desc'],

    'fields' => [
        'voucher_date' => ['type' => 'date', 'required' => true],
        'operation_id' => ['type' => 'relation', 'model' => 'Operation', 'table' => 'operations', 'label' => 'title', 'required' => true],
        'item_id' => ['type' => 'relation', 'model' => 'Item', 'table' => 'items', 'required' => true],
        'qty' => ['type' => 'quantity', 'required' => true],
        'stock_location_id' => ['type' => 'relation', 'model' => 'StockLocation', 'table' => 'stock_locations', 'label' => 'name', 'required' => true],
        'number' => ['type' => 'code', 'max' => 30, 'form' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'উপকরণ ব্যবহার',
            'singular' => 'উপকরণ ব্যবহার',
            'fields' => [
                'voucher_date' => 'তারিখ',
                'operation_id' => 'ফসলের চক্র',
                'item_id' => 'উপকরণ',
                'qty' => 'কতটুকু',
                'stock_location_id' => 'কোন গুদাম থেকে',
                'number' => 'নম্বর',
            ],
        ],
        'en' => [
            'title' => 'Input use',
            'singular' => 'Input use',
            'fields' => [
                'voucher_date' => 'Date',
                'operation_id' => 'Crop cycle',
                'item_id' => 'Input',
                'qty' => 'Quantity',
                'stock_location_id' => 'From store',
                'number' => 'Number',
            ],
        ],
    ],
    'examples' => [
        ['voucher_date' => '2026-12-15', 'qty' => '20'],
        ['voucher_date' => '2026-12-21', 'qty' => '3'],
    ],

    'menu' => false, // reached from the activity and the crop cycle (reported to the lead)
];
