<?php

// M55.03 The bills of a month to the tenants.
// Generated with: php artisan hisab:crud rent_bills. Changed by hand after that (batch 34; keep when regenerating): a bill is proposed from
// the agreement, the charges and the meters, its lines are encrypted, the sum stands in its voucher (rent_bill), and Support\RentBills is
// the only writer. There is no plain edit or delete: a bill is made again or taken back.

return [
    'model' => 'RentBill',
    'table' => 'rent_bills',
    'route' => 'rent_bills',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M55.03',
    'permission' => 'home.rent.bill',
    'menu' => false,
    'order_by' => ['month' => 'desc'],

    'fields' => [
        'month' => ['type' => 'text', 'max' => 7, 'required' => true],
        'kind' => ['type' => 'select', 'options' => ['month', 'extra', 'last'], 'required' => true, 'default' => 'month'],
        'due_on' => ['type' => 'date'],
        'words' => ['type' => 'text', 'max' => 150, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'মাসের বিল', 'singular' => 'বিল', 'fields' => ['month' => 'মাস', 'kind' => 'কোন বিল', 'due_on' => 'কত তারিখের মধ্যে দেবেন', 'words' => 'বিলে লেখা কথা'],
            'options' => ['kind' => ['month' => 'মাসের বিল', 'extra' => 'বাড়তি বিল', 'last' => 'শেষ বিল']]],
        'en' => ['title' => 'Bills of the month', 'singular' => 'Bill', 'fields' => ['month' => 'Month', 'kind' => 'Which bill', 'due_on' => 'To be paid until', 'words' => 'Words on the bill'],
            'options' => ['kind' => ['month' => 'Bill of the month', 'extra' => 'Extra bill', 'last' => 'Last bill']]],
    ],

    'examples' => [
        ['month' => '2026-12', 'kind' => 'month', 'due_on' => '2026-12-10'],
        ['month' => '2026-11', 'kind' => 'extra', 'due_on' => '2026-11-10', 'words' => 'চাবি বানানো'],
    ],
];
