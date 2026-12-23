<?php

// M32.08 Buy an SMS pack (SRS R1 Part 7 §7.12, BR-M32.08-01 to -03).
// The business owner picks one of the admin's packs (M24.12) and how many,
// sees the price, and pays by bKash, Nagad or bank by hand; then enters
// the payment details (M32.04 claim). When the admin approves the payment
// the SMS are added to the balance at once. History of orders and a
// printable money receipt "SK-<YY>-<SEQ>".
// Generated with: php artisan hisab:crud sms_purchases (by php /tmp/w/gen.php
// in the build box). Hand-added after generating (keep when regenerating):
// the total is worked out on the server (pack price × quantity at order
// time, a client value is refused); the pack's name, count and price are
// copied onto the order (BR-M24.12-01); the platform order number; no edit
// and no delete; cancel by the owner or after 7 days with no claim; the
// payment claim form on the order page; the money receipt page.

return [
    'model' => 'SmsOrder',
    'table' => 'sms_orders',
    'route' => 'sms_purchases',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M32.08',
    'permission' => 'core.billing.sms',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'pack_id' => ['type' => 'relation', 'model' => 'SmsPack', 'table' => 'sms_packs', 'required' => true, 'editable' => false],
        'quantity' => ['type' => 'integer', 'min' => 1, 'max' => 20, 'required' => true, 'default' => 1, 'editable' => false],
        // Server computed (total_paisa); never taken from the form.
        'number' => ['type' => 'code', 'max' => 20, 'form' => false, 'searchable' => true],
        'status' => ['type' => 'select', 'options' => ['awaiting_payment', 'paid', 'cancelled'], 'form' => false, 'default' => 'awaiting_payment'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'SMS কিনুন',
            'singular' => 'SMS অর্ডার',
            'fields' => [
                'pack_id' => 'কোন প্যাক',
                'quantity' => 'কয়টি প্যাক',
                'number' => 'অর্ডার নম্বর',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'status' => ['awaiting_payment' => 'টাকার অপেক্ষায়', 'paid' => 'টাকা পাওয়া গেছে', 'cancelled' => 'বাতিল'],
            ],
        ],
        'en' => [
            'title' => 'Buy SMS',
            'singular' => 'SMS order',
            'fields' => [
                'pack_id' => 'Pack',
                'quantity' => 'How many packs',
                'number' => 'Order no.',
                'status' => 'Status',
            ],
            'options' => [
                'status' => ['awaiting_payment' => 'Awaiting payment', 'paid' => 'Paid', 'cancelled' => 'Cancelled'],
            ],
        ],
    ],

    'examples' => [
        ['quantity' => 1],
        ['quantity' => 2],
    ],

    'menu' => false,
];
