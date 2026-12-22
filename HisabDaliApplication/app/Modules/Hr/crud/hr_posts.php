<?php

// M79.01 Posts (বিক্রয়কর্মী, ক্যাশিয়ার ...) and sections (গুদাম, দোকান ...)
// of one business, for the employee form. Generated with: php artisan
// hisab:crud hr_posts. Hand-added after generating (keep when regenerating):
// one name once in its kind, no delete while an employee has it, the
// permission hr.employee.manage. Batch 18.

return [
    'model' => 'HrPost',
    'table' => 'hr_posts',
    'route' => 'hr_posts',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M79.01',
    'permission' => 'hr.employee',
    'menu' => false,
    'order_by' => ['kind' => 'asc', 'name' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['post', 'section'], 'required' => true, 'default' => 'post', 'editable' => false],
        'name' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'active' => ['type' => 'boolean', 'default' => true, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'পদ ও বিভাগ',
            'singular' => 'পদ বা বিভাগ',
            'fields' => ['kind' => 'কোনটা', 'name' => 'নাম', 'active' => 'চালু'],
            'options' => ['kind' => ['post' => 'পদ', 'section' => 'বিভাগ']],
            'help' => ['active' => 'বন্ধ করলে নতুন কাউকে দেওয়া যাবে না; যাঁর আছে তাঁর থাকবে।'],
        ],
        'en' => [
            'title' => 'Posts and sections',
            'singular' => 'Post or section',
            'fields' => ['kind' => 'Which', 'name' => 'Name', 'active' => 'On'],
            'options' => ['kind' => ['post' => 'Post', 'section' => 'Section']],
            'help' => ['active' => 'When off it cannot be given to anybody new; those who have it keep it.'],
        ],
    ],

    'examples' => [
        ['kind' => 'post', 'name' => 'বিক্রয়কর্মী', 'active' => true],
        ['kind' => 'section', 'name' => 'গুদাম', 'active' => true],
    ],
];
