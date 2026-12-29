<?php

// M77.01 Tests of a diagnostic centre: name in its own words, group, usual hours. Definition for: php artisan hisab:crud diag_tests.
// Changed by hand after that (batch 45; keep when regenerating): written by Support\Tests (names in use, the change log), the price from a day on
// stands in a table of its own (diag_test_prices), out of use instead of delete, many at once from pasted lines, the list to hang on the wall.
// No test and no price is proposed.

return [
    'model' => 'DiagTest',
    'table' => 'diag_tests',
    'route' => 'diag_tests',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M77.01',
    'permission' => 'health.diagnostic.test',
    'menu' => false,
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true],
        'short_name' => ['type' => 'text', 'max' => 30, 'searchable' => true, 'help' => true],
        'kind' => ['type' => 'select', 'options' => ['blood', 'urine_stool', 'xray', 'ultrasound', 'ecg_heart', 'other'], 'required' => true, 'default' => 'blood', 'list' => true],
        'price' => ['type' => 'money_or_zero', 'required' => true, 'list' => true, 'help' => true],
        'starts_on' => ['type' => 'date', 'help' => true],
        'hours' => ['type' => 'integer', 'min' => 1, 'max' => 2160, 'help' => true],
        'active' => ['type' => 'boolean', 'default' => true, 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'টেস্ট ও দাম',
            'singular' => 'টেস্ট',
            'fields' => ['name' => 'টেস্টের নাম', 'short_name' => 'ছোট নাম', 'kind' => 'কোন দলে', 'price' => 'দাম (টাকা)', 'starts_on' => 'কবে থেকে এই দাম', 'hours' => 'কাগজ পেতে সাধারণত কত ঘণ্টা', 'active' => 'চালু'],
            'options' => ['kind' => ['blood' => 'রক্ত', 'urine_stool' => 'প্রস্রাব ও মল', 'xray' => 'এক্স-রে', 'ultrasound' => 'আলট্রাসাউন্ড', 'ecg_heart' => 'ইসিজি ও হার্ট', 'other' => 'অন্য']],
            'help' => ['short_name' => 'বিলে তাড়াতাড়ি খুঁজতে। খালি রাখা যায়।', 'price' => 'টাকা না নিলে ০ লিখুন।', 'starts_on' => 'খালি রাখলে আজ থেকে। আগের বিলের দাম বদলায় না।', 'hours' => 'খালি রাখা যায়। বিলে কাগজ দেওয়ার সময় এটা দেখে বসে।'],
        ],
        'en' => [
            'title' => 'Tests and prices',
            'singular' => 'Test',
            'fields' => ['name' => 'Name of the test', 'short_name' => 'Short name', 'kind' => 'Group', 'price' => 'Price (taka)', 'starts_on' => 'This price from which day', 'hours' => 'Usual hours until the papers are ready', 'active' => 'In use'],
            'options' => ['kind' => ['blood' => 'Blood', 'urine_stool' => 'Urine and stool', 'xray' => 'X-ray', 'ultrasound' => 'Ultrasound', 'ecg_heart' => 'ECG and heart', 'other' => 'Other']],
            'help' => ['short_name' => 'To find it quickly on a bill. May stay empty.', 'price' => 'Write 0 if no money is taken.', 'starts_on' => 'Empty means from today. Bills written before keep their price.', 'hours' => 'May stay empty. The time for the papers on a bill is proposed from it.'],
        ],
    ],

    'examples' => [
        ['name' => 'নমুনা টেস্ট এক', 'short_name' => 'ন১', 'kind' => 'blood', 'price' => 0, 'starts_on' => '2027-01-01', 'hours' => 24],
        ['name' => 'নমুনা টেস্ট দুই', 'short_name' => 'ন২', 'kind' => 'xray', 'price' => 0, 'starts_on' => '2027-01-01', 'hours' => null],
    ],
];
