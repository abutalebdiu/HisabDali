<?php

// M79.02 Days on which the business is closed (Eid, Puja, Victory Day ...),
// next to the weekly days off of /panel/hr_settings. Generated with:
// php artisan hisab:crud hr_holidays. Hand-added after generating (keep when
// regenerating): nothing changes in a closed month, the permission
// hr.attendance.manage. Batch 18.

return [
    'model' => 'HrHoliday',
    'table' => 'hr_holidays',
    'route' => 'hr_holidays',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M79.02',
    'permission' => 'hr.attendance',
    'menu' => false,
    'order_by' => ['day' => 'desc'],

    'fields' => [
        'day' => ['type' => 'plan_date', 'required' => true, 'unique' => true],
        'name' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ছুটির দিন',
            'singular' => 'ছুটির দিন',
            'fields' => ['day' => 'তারিখ', 'name' => 'কীসের ছুটি'],
        ],
        'en' => [
            'title' => 'Holidays',
            'singular' => 'Holiday',
            'fields' => ['day' => 'Date', 'name' => 'What for'],
        ],
    ],

    'examples' => [
        ['day' => '2026-12-16', 'name' => 'বিজয় দিবস'],
        ['day' => '2027-02-21', 'name' => 'একুশে ফেব্রুয়ারি'],
    ],
];
