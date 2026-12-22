<?php

// M79.03 Kinds of leave (ছুটির ধরন) of one business. The usual ones with the
// starting values of config('hisabdali.leave.kinds') are written when leave
// is opened for the first time (LeaveKinds::ensure); the owner changes them.
// Generated with: php artisan hisab:crud hr_leave_kinds. Hand-added after
// generating (keep when regenerating): rules between the fields, the change
// log, one main right for every change, no delete of a kind in use. Batch 19.

return [
    'model' => 'HrLeaveKind',
    'table' => 'hr_leave_kinds',
    'route' => 'hr_leave_kinds',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M79.03',
    'permission' => 'hr.leave',
    'menu' => false,
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 60, 'required' => true, 'unique' => true, 'searchable' => true],
        'paid' => ['type' => 'boolean', 'default' => true, 'help' => true],
        'days_a_year' => ['type' => 'integer', 'min' => 1, 'max' => 366, 'help' => true],
        'worked_days' => ['type' => 'integer', 'min' => 1, 'max' => 366, 'help' => true],
        'part_year' => ['type' => 'boolean', 'default' => false, 'help' => true, 'list' => false],
        'after_months' => ['type' => 'integer', 'min' => 0, 'max' => 60, 'required' => true, 'default' => 0, 'help' => true, 'list' => false],
        'most_at_once' => ['type' => 'integer', 'min' => 1, 'max' => 366, 'help' => true, 'list' => false],
        'carry' => ['type' => 'boolean', 'default' => false, 'help' => true],
        'carry_most' => ['type' => 'integer', 'min' => 1, 'max' => 366, 'help' => true, 'list' => false],
        'half_days' => ['type' => 'boolean', 'default' => true, 'list' => false],
        'count_off' => ['type' => 'boolean', 'default' => false, 'help' => true, 'list' => false],
        'paper_after' => ['type' => 'integer', 'min' => 0, 'max' => 366, 'help' => true, 'list' => false],
        'active' => ['type' => 'boolean', 'default' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ছুটির ধরন',
            'singular' => 'ছুটির ধরন',
            'fields' => [
                'name' => 'নাম', 'paid' => 'বেতনসহ ছুটি', 'days_a_year' => 'বছরে কত দিন', 'worked_days' => 'কত দিন কাজে এক দিন ছুটি জমে', 'part_year' => 'বছরের মাঝে যোগ দিলে মাস ধরে কম',
                'after_months' => 'চাকরির কত মাস পরে পাবেন', 'most_at_once' => 'একবারে সবচেয়ে বেশি কত দিন', 'carry' => 'না নিলে পরের বছরে যায়', 'carry_most' => 'সবচেয়ে বেশি কত দিন জমে',
                'half_days' => 'অর্ধেক দিন নেওয়া যায়', 'count_off' => 'মাঝের বন্ধের দিনও গোনা হয়', 'paper_after' => 'কত দিনের বেশি হলে কাগজ লাগে', 'active' => 'চালু',
            ],
            'help' => [
                'paid' => 'টিক না থাকলে ছুটির দিনের বেতন কাটা হবে।',
                'days_a_year' => 'সীমা না থাকলে খালি রাখুন।',
                'worked_days' => 'যেমন ১৮ লিখলে ১৮ দিন কাজে এলে ১ দিন ছুটি জমে। বছরে নির্দিষ্ট দিন থাকলে এটা খালি রাখুন।',
                'part_year' => 'যে বছর যোগ দিয়েছেন শুধু সেই বছরের জন্য।',
                'after_months' => 'শুরু থেকেই পেলে ০।',
                'most_at_once' => 'সীমা না থাকলে খালি রাখুন।',
                'carry' => 'বদলালে আগের বছরের জমাও নতুন নিয়মে গোনা হয়।',
                'carry_most' => 'সীমা না থাকলে খালি রাখুন।',
                'count_off' => 'সাপ্তাহিক ছুটি বা উৎসবের দিন ছুটির মাঝে পড়লে সেটাও ছুটির দিন হিসেবে গোনা হবে।',
                'paper_after' => 'যেমন ২ লিখলে ৩ দিন বা তার বেশি ছুটিতে ডাক্তারের কাগজ বা অন্য কাগজ চাইবে। না লাগলে খালি রাখুন।',
            ],
        ],
        'en' => [
            'title' => 'Kinds of leave',
            'singular' => 'Kind of leave',
            'fields' => [
                'name' => 'Name', 'paid' => 'Leave with pay', 'days_a_year' => 'Days a year', 'worked_days' => 'Days of work that earn one day', 'part_year' => 'Fewer days in the year of joining',
                'after_months' => 'Months of service before it starts', 'most_at_once' => 'Most days at once', 'carry' => 'Days not taken go to the next year', 'carry_most' => 'Most days that can be kept',
                'half_days' => 'Half days can be taken', 'count_off' => 'Days off in between count too', 'paper_after' => 'A paper is needed for more than this many days', 'active' => 'On',
            ],
            'help' => [
                'paid' => 'Without the tick, pay is taken off for these days.',
                'days_a_year' => 'Leave empty when there is no limit.',
                'worked_days' => 'With 18, every 18 days of work earn 1 day of leave. Leave empty when a year has a fixed number of days.',
                'part_year' => 'Only for the year in which they joined, month by month.',
                'after_months' => '0 when it starts at once.',
                'most_at_once' => 'Leave empty when there is no limit.',
                'carry' => 'After a change, days kept from earlier years are counted by the new rule too.',
                'carry_most' => 'Leave empty when there is no limit.',
                'count_off' => 'A weekly day off or holiday in the middle of the leave counts as a day of leave.',
                'paper_after' => 'With 2, a leave of 3 days or more needs a doctor\'s or other paper. Leave empty when none is needed.',
            ],
        ],
    ],

    'examples' => [
        ['name' => 'বিয়ের ছুটি', 'paid' => true, 'days_a_year' => 5, 'worked_days' => null, 'part_year' => false, 'after_months' => 6, 'most_at_once' => 5, 'carry' => false, 'carry_most' => null, 'half_days' => false, 'count_off' => true, 'paper_after' => 2, 'active' => true],
        ['name' => 'পরীক্ষার ছুটি', 'paid' => false, 'days_a_year' => 7, 'worked_days' => null, 'part_year' => false, 'after_months' => 0, 'most_at_once' => null, 'carry' => false, 'carry_most' => null, 'half_days' => true, 'count_off' => false, 'paper_after' => null, 'active' => true],
    ],
];
