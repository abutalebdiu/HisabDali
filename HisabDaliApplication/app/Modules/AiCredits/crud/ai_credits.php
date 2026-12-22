<?php

// M32.07 Buy AI credit (Plan/01 M32), business panel. The owner picks one of
// the admin's packs and how many, pays by bKash, Nagad or bank by hand and
// enters the payment details, like an SMS pack (M32.08, M32.04). When the
// admin approves the payment the credit is there at once.
// Generated with: php artisan hisab:crud ai_credits. Hand-added after
// generating (keep when regenerating): the balance, the use per day and the
// credit book on the same page; the total worked out on the server; the
// pack copied onto the order; the platform order number; no edit and no
// delete; cancel by the owner or after 7 days with no payment details; the
// payment form, the money receipt, and the paid price written as the
// business's own expense.

return [
    'model' => 'AiCreditOrder',
    'table' => 'ai_credit_orders',
    'route' => 'ai_credits',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M32.07',
    'permission' => 'core.billing.ai_credit',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'pack_id' => ['type' => 'relation', 'model' => 'AiCreditPack', 'table' => 'ai_credit_packs', 'required' => true, 'editable' => false],
        'quantity' => ['type' => 'integer', 'min' => 1, 'max' => 10, 'required' => true, 'default' => 1, 'editable' => false],
        // Server computed; never taken from the form.
        'number' => ['type' => 'code', 'max' => 20, 'form' => false, 'searchable' => true],
        'status' => ['type' => 'select', 'options' => ['awaiting_payment', 'paid', 'cancelled', 'reversed'], 'form' => false, 'default' => 'awaiting_payment'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'AI ক্রেডিট',
            'singular' => 'AI ক্রেডিট অর্ডার',
            'fields' => [
                'pack_id' => 'কোন প্যাক',
                'quantity' => 'কয়টি প্যাক',
                'number' => 'অর্ডার নম্বর',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'status' => ['awaiting_payment' => 'টাকার অপেক্ষায়', 'paid' => 'টাকা পাওয়া গেছে', 'cancelled' => 'বাতিল', 'reversed' => 'টাকা মেলেনি, ফেরানো'],
            ],
        ],
        'en' => [
            'title' => 'AI credit',
            'singular' => 'AI credit order',
            'fields' => [
                'pack_id' => 'Pack',
                'quantity' => 'How many packs',
                'number' => 'Order no.',
                'status' => 'Status',
            ],
            'options' => [
                'status' => ['awaiting_payment' => 'Awaiting payment', 'paid' => 'Paid', 'cancelled' => 'Cancelled', 'reversed' => 'Taken back: payment not found'],
            ],
        ],
    ],

    'examples' => [
        ['quantity' => 1],
        ['quantity' => 2],
    ],

    'menu' => false,
];
