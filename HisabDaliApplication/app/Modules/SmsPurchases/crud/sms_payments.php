<?php

// M32.04 Manual payment check, R1: SMS packs only (SRS R1 Part 7 §7.11,
// BR-M32.04-01 to -03). A business that paid for an SMS order by bKash,
// Nagad or bank enters the transaction ID; the HisabDali admin checks it
// against the provider statement and approves (the SMS go to the balance
// at once, in the same transaction) or rejects it with a reason.
// Generated with: php artisan hisab:crud sms_payments (by php /tmp/w/gen.php in
// the build box). Hand-added after generating (keep when regenerating): no
// add, edit or delete for the admin; a queue (oldest waiting first) with
// approve and reject; the same transaction ID and method can be used once
// on the platform (MSG-M32.04-01); the ID format per method
// (MSG-M32.04-03); the amount received must equal the order total unless
// "কম বা বেশি পাওয়া গেছে" is ticked with a note; every decision audited.

return [
    'model' => 'PaymentClaim',
    'table' => 'payment_claims',
    'route' => 'sms_payments',
    'area' => 'admin',
    'module' => 'M32.04',
    'permission' => 'admin.sms',
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'method' => ['type' => 'select', 'options' => ['bkash', 'nagad', 'bank'], 'required' => true, 'default' => 'bkash'],
        // Encrypted by hand; only the last 4 digits are shown.
        'sender_account' => ['type' => 'text', 'max' => 20, 'required' => true, 'list' => false],
        'txn_id' => ['type' => 'text', 'max' => 30, 'required' => true, 'searchable' => true],
        // Stored as amount_paid_paisa by hand.
        'amount_paid' => ['type' => 'money', 'required' => true],
        'paid_on' => ['type' => 'date', 'required' => true],
        'status' => ['type' => 'select', 'options' => ['pending', 'approved', 'rejected'], 'form' => false, 'default' => 'pending'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'SMS-এর টাকা যাচাই',
            'singular' => 'টাকার দাবি',
            'fields' => [
                'method' => 'কীভাবে দিলেন',
                'sender_account' => 'কোন নম্বর বা অ্যাকাউন্ট থেকে',
                'txn_id' => 'Transaction ID',
                'amount_paid' => 'কত দিলেন',
                'paid_on' => 'কবে',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'method' => ['bkash' => 'বিকাশ', 'nagad' => 'নগদ', 'bank' => 'ব্যাংক'],
                'status' => ['pending' => 'যাচাইয়ের অপেক্ষায়', 'approved' => 'অনুমোদিত', 'rejected' => 'বাতিল'],
            ],
        ],
        'en' => [
            'title' => 'SMS payment check',
            'singular' => 'Payment claim',
            'fields' => [
                'method' => 'Paid by',
                'sender_account' => 'From number or account',
                'txn_id' => 'Transaction ID',
                'amount_paid' => 'Amount paid',
                'paid_on' => 'Date',
                'status' => 'Status',
            ],
            'options' => [
                'method' => ['bkash' => 'bKash', 'nagad' => 'Nagad', 'bank' => 'Bank'],
                'status' => ['pending' => 'Waiting for check', 'approved' => 'Approved', 'rejected' => 'Rejected'],
            ],
        ],
    ],

    'examples' => [
        ['method' => 'bkash', 'sender_account' => '01712345678', 'txn_id' => 'BK7A2C9X1Q', 'amount_paid' => '200', 'paid_on' => '2026-12-10'],
        ['method' => 'bank', 'sender_account' => '1234567890', 'txn_id' => 'DBBL-55821', 'amount_paid' => '380', 'paid_on' => '2026-12-11'],
    ],

    'menu' => false,
];
