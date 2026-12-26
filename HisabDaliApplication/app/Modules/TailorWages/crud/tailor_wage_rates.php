<?php

// M62.04 What the shop pays a tailor for a piece, by garment and part of the work. Definition for: php artisan hisab:crud tailor_wage_rates.
// Changed by hand after that (batch 38; keep when regenerating): written by Support\Rates (a rate that was reckoned with stays), garment and
// tailor are picked, one form for all parts of a garment, no page of its own.

return [
    'model' => 'TailorWageRate',
    'table' => 'tailor_wage_rates',
    'route' => 'tailor_wage_rates',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M62.04',
    'permission' => 'commerce.tailoring.wage',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'part' => ['type' => 'select', 'options' => ['whole', 'cut', 'sew', 'finish'], 'required' => true, 'default' => 'whole'],
        'urgent' => ['type' => 'boolean', 'default' => false, 'help' => true],
        'rate' => ['type' => 'money', 'required' => true, 'list' => true],
        'starts_on' => ['type' => 'date', 'required' => true, 'help' => true],
        'note' => ['type' => 'text', 'max' => 120, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'মজুরির হার',
            'singular' => 'মজুরির হার',
            'fields' => ['part' => 'কোন কাজের', 'urgent' => 'জরুরি অর্ডারের হার', 'rate' => 'একটার মজুরি', 'starts_on' => 'কবে থেকে', 'note' => 'নোট'],
            'options' => ['part' => ['whole' => 'পুরো কাপড়', 'cut' => 'কাটা', 'sew' => 'সেলাই', 'finish' => 'ফিনিশিং']],
            'help' => ['urgent' => 'টিক দিলে শুধু জরুরি অর্ডারের কাপড়ে এই হার ধরে।', 'starts_on' => 'এই দিন থেকে তৈরি হওয়া কাপড়ে এই হার। আগের হিসাব বদলায় না।'],
        ],
        'en' => [
            'title' => 'Wage rates',
            'singular' => 'Wage rate',
            'fields' => ['part' => 'For which work', 'urgent' => 'Rate for urgent orders', 'rate' => 'Wage for one', 'starts_on' => 'From which day', 'note' => 'Note'],
            'options' => ['part' => ['whole' => 'Whole piece', 'cut' => 'Cutting', 'sew' => 'Sewing', 'finish' => 'Finishing']],
            'help' => ['urgent' => 'When ticked, this rate is only for clothes of urgent orders.', 'starts_on' => 'For clothes that are ready from this day on. Earlier reckonings stay.'],
        ],
    ],

    'examples' => [
        ['part' => 'whole', 'urgent' => false, 'rate' => 0, 'starts_on' => '2027-01-01'],
        ['part' => 'cut', 'urgent' => false, 'rate' => 0, 'starts_on' => '2027-01-01'],
    ],
];
