<?php

// M32.03 Payment history of a platform invoice, with the manual check of
// M32.04 used for the monthly fee as well. Generated with: php artisan
// hisab:crud invoice_payments (by /tmp/w/gen.php in the build box, same
// builder and stubs).
// Hand-added after generating (keep when regenerating): no add, edit or
// delete; the owner sends the payment details from the panel or the admin
// records money already received; the admin approves (every business on the
// invoice is active at once) or rejects with a reason; the sender account is
// encrypted; the rules for methods and transaction IDs are those of the SMS
// payments (SmsPurchaseSettings), and one ID is used once on the platform.

return [
    'model' => 'InvoicePayment',
    'table' => 'invoice_payments',
    'route' => 'invoice_payments',
    'area' => 'admin',
    'module' => 'M32.03',
    'permission' => 'admin.billing.invoice',
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'method' => ['type' => 'select', 'options' => ['bkash', 'nagad', 'bank', 'cash'], 'required' => true, 'default' => 'bkash'],
        'sender_account' => ['type' => 'text', 'max' => 20, 'required' => false, 'list' => false],
        'txn_id' => ['type' => 'text', 'max' => 30, 'required' => true, 'searchable' => true],
        'amount_paid' => ['type' => 'money', 'required' => true],
        'paid_on' => ['type' => 'date', 'required' => true],
        'status' => ['type' => 'select', 'options' => ['pending', 'approved', 'rejected'], 'required' => true, 'default' => 'pending', 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ফি-র টাকা যাচাই',
            'singular' => 'টাকার তথ্য',
            'fields' => ['method' => 'কীভাবে দিলেন', 'sender_account' => 'কোন নম্বর বা অ্যাকাউন্ট থেকে', 'txn_id' => 'Transaction ID', 'amount_paid' => 'কত দিলেন', 'paid_on' => 'কবে', 'status' => 'অবস্থা'],
            'options' => ['method' => ['bkash' => 'বিকাশ', 'nagad' => 'নগদ', 'bank' => 'ব্যাংক', 'cash' => 'হাতে হাতে'], 'status' => ['pending' => 'যাচাইয়ের অপেক্ষায়', 'approved' => 'অনুমোদিত', 'rejected' => 'বাতিল']],
        ],
        'en' => [
            'title' => 'Fee payment check',
            'singular' => 'Payment',
            'fields' => ['method' => 'How it was paid', 'sender_account' => 'From which number or account', 'txn_id' => 'Transaction ID', 'amount_paid' => 'Amount paid', 'paid_on' => 'Date', 'status' => 'Status'],
            'options' => ['method' => ['bkash' => 'bKash', 'nagad' => 'Nagad', 'bank' => 'Bank', 'cash' => 'Cash'], 'status' => ['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected']],
        ],
    ],

    'examples' => [
        ['method' => 'bkash', 'sender_account' => '01711000000', 'txn_id' => 'BK7A2C9X1Q', 'amount_paid' => '199.00', 'paid_on' => '2026-12-20'],
        ['method' => 'nagad', 'sender_account' => '01811000000', 'txn_id' => '7A2C9X1Q', 'amount_paid' => '399.00', 'paid_on' => '2026-12-21'],
    ],

    'menu' => false,
];
