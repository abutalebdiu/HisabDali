<?php

// M13.14 Meter readings and prepaid recharges (রিডিং ও রিচার্জ) of one
// business (SRS R1 Part 7 §7.5). Pages are nested under a meter
// (/panel/meters/{meter}/readings/create, /panel/meters/{meter}/recharge).
// Generated with: php artisan hisab:crud meter_readings. Hand-added after
// generating (keep when regenerating): no own list or edit page (the meter
// page lists them), units used and the estimate worked out on the server
// (BR-M13.14-01), the unusual-use check with a confirm tick (BR-M13.14-02),
// the recharge row with its EX voucher, only the newest reading can be
// deleted.

return [
    'model' => 'MeterReading',
    'table' => 'meter_readings',
    'route' => 'meter_readings',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M13.14',
    'permission' => 'core.ledger.meter',
    'order_by' => ['reading_on' => 'desc'],

    'fields' => [
        'meter_id' => ['type' => 'relation', 'model' => 'Meter', 'table' => 'meters', 'label' => 'name', 'required' => true],
        'reading_on' => ['type' => 'date', 'required' => true],
        'reading_value' => ['type' => 'quantity', 'required' => true],
        'meter_reset' => ['type' => 'boolean', 'default' => false],
        'token_no' => ['type' => 'text', 'max' => 30, 'searchable' => true, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'মিটার রিডিং',
            'singular' => 'রিডিং',
            'fields' => [
                'meter_id' => 'মিটার',
                'reading_on' => 'কবে',
                'reading_value' => 'রিডিং',
                'meter_reset' => 'মিটার বদলানো বা শূন্য থেকে',
                'token_no' => 'Token নম্বর',
            ],
        ],
        'en' => [
            'title' => 'Meter readings',
            'singular' => 'Reading',
            'fields' => [
                'meter_id' => 'Meter',
                'reading_on' => 'Date',
                'reading_value' => 'Reading',
                'meter_reset' => 'Meter replaced or reset',
                'token_no' => 'Token no.',
            ],
        ],
    ],
    'examples' => [
        ['reading_on' => '2026-12-01', 'reading_value' => '12345', 'meter_reset' => '0', 'token_no' => ''],
        ['reading_on' => '2026-12-10', 'reading_value' => '12445', 'meter_reset' => '0', 'token_no' => ''],
    ],

    'menu' => false,
];
