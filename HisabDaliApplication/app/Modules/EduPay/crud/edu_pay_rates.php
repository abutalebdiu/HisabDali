<?php

// M74.04 What a teacher of a coaching centre gets, for a class held or for each student a month. Definition for: php artisan hisab:crud edu_pay_rates.
// Changed by hand after that (batch 44; keep when regenerating): the pages stand under /panel/coaching_pay/rates, teacher and batch are picked,
// Support\Rates writes (a rate that was reckoned with stays), no page of its own.

return [
    'model' => 'EduPayRate',
    'table' => 'edu_pay_rates',
    'route' => 'edu_pay_rates',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M74.04',
    'permission' => 'education.coaching.pay',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['lesson', 'student'], 'required' => true, 'default' => 'lesson'],
        'amount' => ['type' => 'money', 'required' => true, 'list' => true, 'help' => true],
        'starts_on' => ['type' => 'date', 'required' => true, 'help' => true],
        'note' => ['type' => 'text', 'max' => 120, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'সম্মানীর হার',
            'singular' => 'সম্মানীর হার',
            'fields' => ['kind' => 'কীসের হিসাবে', 'amount' => 'কত টাকা', 'starts_on' => 'কবে থেকে', 'note' => 'নোট'],
            'options' => ['kind' => ['lesson' => 'ক্লাস হিসাবে', 'student' => 'ছাত্র হিসাবে']],
            'help' => ['amount' => '০ লিখলে এই দিন থেকে আর হিসাব হবে না।', 'starts_on' => 'ছাত্র হিসাবে হলে মাসের ১ তারিখ দিন।'],
        ],
        'en' => [
            'title' => 'Pay rates',
            'singular' => 'Pay rate',
            'fields' => ['kind' => 'Counted by', 'amount' => 'How much', 'starts_on' => 'From which day', 'note' => 'Note'],
            'options' => ['kind' => ['lesson' => 'By the class', 'student' => 'By the student']],
            'help' => ['amount' => 'With 0 nothing is counted from that day on.', 'starts_on' => 'By the student: the 1st of a month.'],
        ],
    ],

    'examples' => [
        ['kind' => 'lesson', 'amount' => 0, 'starts_on' => '2027-01-01'],
        ['kind' => 'student', 'amount' => 0, 'starts_on' => '2027-01-01'],
    ],
];
