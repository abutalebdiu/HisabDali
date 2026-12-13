<?php

// M07.02 Attendance and wages: one attendance row = one worker on one day
// (SRS R1 Part 3b M07.02 "Rows"). Business panel.
// Generated with: php artisan hisab:crud attendance (by php /tmp/w/gen.php
// in the build box). Hand-added after generating (keep when regenerating):
// the one-day sheet for many workers (quick mark), wage worked out on the
// server (FR-M07.02-04), the wage bill posted through Posting (wage_bill.v1),
// "এখনই দিলাম" as a linked wage payment, edit replaces the posting, cancel
// reverses it, warnings for a second row on the same day.

return [
    'model' => 'Attendance',
    'table' => 'labour_attendances',
    'route' => 'attendance',
    'area' => 'panel',
    'scope' => 'business',
    'permission' => 'agri.labor.attendance',
    'module' => 'M07.02',
    'order_by' => ['worked_on' => 'desc'],

    'fields' => [
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'required' => true],
        'worked_on' => ['type' => 'date', 'required' => true],
        'work' => ['type' => 'text', 'max' => 80, 'searchable' => true],
        'pay_basis' => ['type' => 'select', 'options' => ['day', 'contract'], 'required' => true, 'default' => 'day'],
        'day_portion' => ['type' => 'select', 'options' => ['full', 'half'], 'default' => 'full'],
        'headcount' => ['type' => 'integer', 'min' => 1, 'max' => 50, 'required' => true, 'default' => 1],
        'qty' => ['type' => 'quantity'],
        'rate' => ['type' => 'money_or_zero'],
        'amount' => ['type' => 'money_or_zero'],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'হাজিরা',
            'singular' => 'হাজিরা',
            'fields' => ['party_id' => 'শ্রমিক', 'worked_on' => 'তারিখ', 'work' => 'কী কাজ', 'pay_basis' => 'মজুরির ধরন', 'day_portion' => 'পুরো বা অর্ধেক দিন', 'headcount' => 'কয়জন', 'qty' => 'মোট দিন', 'rate' => 'দৈনিক মজুরি', 'amount' => 'মজুরি', 'notes' => 'নোট'],
            'options' => ['pay_basis' => ['day' => 'দিন হিসাবে', 'contract' => 'চুক্তিতে'], 'day_portion' => ['full' => 'পুরো দিন', 'half' => 'অর্ধেক দিন']],
        ],
        'en' => [
            'title' => 'Attendance',
            'singular' => 'Attendance',
            'fields' => ['party_id' => 'Worker', 'worked_on' => 'Date', 'work' => 'Work', 'pay_basis' => 'Pay basis', 'day_portion' => 'Full or half day', 'headcount' => 'People', 'qty' => 'Worker-days', 'rate' => 'Daily wage', 'amount' => 'Wage', 'notes' => 'Note'],
            'options' => ['pay_basis' => ['day' => 'By the day', 'contract' => 'On contract'], 'day_portion' => ['full' => 'Full day', 'half' => 'Half day']],
        ],
    ],

    'examples' => [
        ['worked_on' => '2026-12-10', 'work' => 'মাটি তোলা', 'pay_basis' => 'day', 'day_portion' => 'full', 'headcount' => 2, 'qty' => '2', 'rate' => '600', 'amount' => '1200', 'notes' => null],
        ['worked_on' => '2026-12-11', 'work' => 'আলু লাগানো', 'pay_basis' => 'contract', 'day_portion' => null, 'headcount' => 4, 'qty' => null, 'rate' => null, 'amount' => '3000', 'notes' => null],
    ],

    'menu' => false,
];
