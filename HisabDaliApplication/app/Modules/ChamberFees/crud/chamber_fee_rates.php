<?php

// M76.02 The list of fees of a doctor's chamber: kind of visit, taka, from which day. Definition for: php artisan hisab:crud chamber_fee_rates.
// Changed by hand after that (batch 44; keep when regenerating): written by Support\FeeRates (one row for a kind and a day, no sum in the change log),
// list and form live under /panel/chamber_fees/rates, with a paper to hang in the chamber. No fee is proposed.

return [
    'model' => 'ChamberFeeRate',
    'table' => 'chamber_fee_rates',
    'route' => 'chamber_fee_rates',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M76.02',
    'permission' => 'health.chamber.fee',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['new', 'old', 'report'], 'required' => true, 'default' => 'new', 'list' => true],
        'amount' => ['type' => 'money_or_zero', 'required' => true, 'list' => true, 'help' => true],
        'starts_on' => ['type' => 'date', 'required' => true, 'help' => true],
        'within_days' => ['type' => 'integer', 'help' => true],
        // Only because the generator wants a text to search; taken out by hand (no words of anybody belong here).
        'note' => ['type' => 'text', 'max' => 60, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ফি-র তালিকা',
            'singular' => 'ফি',
            'fields' => ['kind' => 'কার জন্য', 'amount' => 'ফি (টাকা)', 'starts_on' => 'কবে থেকে', 'within_days' => 'শেষ দেখানোর কত দিনের মধ্যে', 'note' => 'নোট'],
            'options' => ['kind' => ['new' => 'নতুন রোগী', 'old' => 'পুরোনো রোগী', 'report' => 'রিপোর্ট দেখানো']],
            'help' => ['amount' => 'ফি না নিলে ০ লিখুন।', 'starts_on' => 'এই দিন থেকে নতুন ফি। আগে নেওয়া ফি বদলায় না।', 'within_days' => 'যেমন এত দিনের মধ্যে এলে এই ফি। খালি রাখলে প্রতিবার ডেস্কে যিনি আছেন তিনি ঠিক করবেন।'],
        ],
        'en' => [
            'title' => 'List of fees',
            'singular' => 'Fee',
            'fields' => ['kind' => 'For whom', 'amount' => 'Fee (taka)', 'starts_on' => 'From which day', 'within_days' => 'Within how many days of the last visit', 'note' => 'Note'],
            'options' => ['kind' => ['new' => 'New patient', 'old' => 'Old patient', 'report' => 'Showing a report']],
            'help' => ['amount' => 'Write 0 if no fee is taken.', 'starts_on' => 'The new fee counts from this day. Fees taken before stay as they are.', 'within_days' => 'Who comes back within so many days pays this fee. Left empty, the desk decides each time.'],
        ],
    ],

    'examples' => [
        ['kind' => 'new', 'amount' => 0, 'starts_on' => '2027-01-01', 'within_days' => null],
        ['kind' => 'old', 'amount' => 0, 'starts_on' => '2027-01-02', 'within_days' => null],
    ],
];
