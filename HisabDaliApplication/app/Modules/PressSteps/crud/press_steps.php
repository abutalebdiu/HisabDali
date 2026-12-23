<?php

// M46.03 The steps of the work of a printing press. Definition for: php artisan hisab:crud press_steps. Changed by hand
// after that (batch 29): the index is the board of the workshop, the list is /panel/press_steps/list; for which kinds
// of job; out of use instead of delete.

return [
    'model' => 'PressStep',
    'table' => 'press_steps',
    'route' => 'press_steps',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M46.03',
    'permission' => 'service.press.job',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 60, 'required' => true, 'searchable' => true, 'help' => true],
        'needs_proof' => ['type' => 'boolean', 'default' => false, 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 999, 'default' => 0, 'help' => true],
        'active' => ['type' => 'boolean', 'default' => true, 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কাজের ধাপ', 'singular' => 'ধাপ',
            'fields' => ['name' => 'ধাপের নাম', 'needs_proof' => 'শুরুর আগে প্রুফে গ্রাহকের সম্মতি লাগে', 'sort' => 'ক্রম', 'active' => 'চালু'],
            'help' => ['name' => 'যেমন: প্লেট, ছাপা, কাটিং', 'needs_proof' => 'সাধারণত প্লেট ও ছাপার জন্য', 'sort' => 'ছোট নম্বর আগে আসে'],
        ],
        'en' => [
            'title' => 'Steps of the work', 'singular' => 'Step',
            'fields' => ['name' => 'Name of the step', 'needs_proof' => 'Needs the customer\'s yes to the proof before it starts', 'sort' => 'Order', 'active' => 'In use'],
            'help' => ['name' => 'For example: plate, printing, cutting', 'needs_proof' => 'Usually for plates and printing', 'sort' => 'Small numbers come first'],
        ],
    ],

    'examples' => [
        ['name' => 'ডিজাইন', 'needs_proof' => false, 'sort' => 1],
        ['name' => 'ছাপা', 'needs_proof' => true, 'sort' => 4],
    ],
];
