<?php

// M32.07 AI credit payments checked by hand (admin), the same way as the SMS
// payments (M32.04): the business sends the transaction ID, the admin
// compares it with the bKash, Nagad or bank statement and approves (the
// credit is added at once, in the same transaction) or rejects it.
// Generated with: php artisan hisab:crud ai_credit_payments. Hand-added
// after generating (keep when regenerating): no add, edit or delete; a queue
// with approve and reject; one transaction ID once per method on the whole
// platform (SMS, fees and AI credit together); the amount must equal the
// total unless marked with a note; a paid order can be taken back with a
// reason when the money turns out not to be there; every decision audited.

return [
    'model' => 'AiCreditPayment',
    'table' => 'ai_credit_payments',
    'route' => 'ai_credit_payments',
    'area' => 'admin',
    'module' => 'M32.07',
    'permission' => 'admin.billing',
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
            'title' => 'AI ক্রেডিটের টাকা যাচাই',
            'singular' => 'টাকার তথ্য',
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
            'title' => 'AI credit payment check',
            'singular' => 'Payment details',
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
        ['method' => 'bkash', 'sender_account' => '01712345678', 'txn_id' => 'BK7A2C9X1Q', 'amount_paid' => '100', 'paid_on' => '2026-12-20'],
        ['method' => 'bank', 'sender_account' => '1234567890', 'txn_id' => 'DBBL-55821', 'amount_paid' => '800', 'paid_on' => '2026-12-21'],
    ],

    'menu' => false,
];
