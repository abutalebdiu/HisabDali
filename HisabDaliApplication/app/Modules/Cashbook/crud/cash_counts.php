<?php

// M13.02 Cash count "ক্যাশ মেলানো" (SRS R1 Part 4b M13.02, cash count fields,
// FR-M13.02-10 to -16, BR-M13.02-05 to -08). Business panel.
// Generated with: php artisan hisab:crud cash_counts (by php /tmp/w/gen.php in
// the build box). Hand-added after generating (keep when regenerating): the
// book balance is read under a row lock on the account and compared with
// the figure the form showed (book_changed, MSG-M13.02-15); a difference is
// posted as a cash_count voucher (Dr/Cr 5920) through the voucher engine
// or only recorded; no edit and no delete; a posted count is reversed with
// a reason (FR-M13.02-13).

return [
    'model' => 'CashCount',
    'table' => 'cash_counts',
    'route' => 'cash_counts',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M13.02',
    'permission' => 'core.ledger.cashbook',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'account_id' => ['type' => 'relation', 'model' => 'Account', 'table' => 'accounts', 'required' => true, 'editable' => false],
        'counted_amount' => ['type' => 'money_or_zero', 'required' => true, 'editable' => false],
        'book_balance_seen' => ['type' => 'money_or_zero', 'required' => true, 'editable' => false, 'list' => false],
        'post_difference' => ['type' => 'boolean', 'default' => true, 'list' => false],
        'reason' => ['type' => 'text', 'min' => 10, 'max' => 250, 'searchable' => true],
        'status' => ['type' => 'select', 'options' => ['matched', 'posted', 'recorded', 'reversed'], 'form' => false, 'default' => 'matched'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ক্যাশ মেলানো',
            'singular' => 'ক্যাশ মেলানো',
            'fields' => ['account_id' => 'কোন অ্যাকাউন্ট', 'counted_amount' => 'গুনে পাওয়া টাকা', 'book_balance_seen' => 'হিসাবে আছে', 'post_difference' => 'পার্থক্য হিসাবে তুলুন', 'reason' => 'কারণ', 'status' => 'অবস্থা'],
            'options' => ['status' => ['matched' => 'মিলেছে', 'posted' => 'পার্থক্য তোলা হয়েছে', 'recorded' => 'শুধু লেখা', 'reversed' => 'বাতিল']],
        ],
        'en' => [
            'title' => 'Cash counts',
            'singular' => 'Cash count',
            'fields' => ['account_id' => 'Account', 'counted_amount' => 'Amount counted', 'book_balance_seen' => 'In the books', 'post_difference' => 'Post the difference', 'reason' => 'Reason', 'status' => 'Status'],
            'options' => ['status' => ['matched' => 'Matched', 'posted' => 'Difference posted', 'recorded' => 'Recorded only', 'reversed' => 'Reversed']],
        ],
    ],

    // SRS BR-M13.02-05: book ৳14,500.00; counted ৳14,450.00 (short ৳50.00).
    'examples' => [
        ['counted_amount' => '14450', 'book_balance_seen' => '14500', 'post_difference' => true, 'reason' => 'চা-নাস্তার খরচ লেখা হয়নি'],
        ['counted_amount' => '14500', 'book_balance_seen' => '14500', 'post_difference' => false, 'reason' => null],
    ],

    'menu' => false,
];
