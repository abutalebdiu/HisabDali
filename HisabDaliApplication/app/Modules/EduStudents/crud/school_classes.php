<?php

// M73.01 Classes and sections of a school or madrasa. Definition for: php artisan hisab:crud school_classes.
// Changed by hand after that (batch 43; keep when regenerating): the table is edu_groups, shared with the batches of a coaching centre (house),
// written by Support\Groups only, closed instead of deleted, a button writes the usual classes.

return [
    'model' => 'EduGroup',
    'table' => 'edu_groups',
    'route' => 'school_classes',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M73.01',
    'permission' => 'education.school.student',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 80, 'required' => true, 'list' => true, 'searchable' => true],
        'section' => ['type' => 'text', 'max' => 40, 'list' => true],
        'seats' => ['type' => 'integer', 'min' => 1, 'max' => 1000, 'list' => true, 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ক্লাস', 'singular' => 'ক্লাস',
            'fields' => ['name' => 'ক্লাসের নাম', 'section' => 'শাখা', 'seats' => 'আসন', 'sort' => 'তালিকায় কত নম্বরে'],
            'help' => ['seats' => 'খালি রাখলে কোনো সীমা নেই।', 'sort' => 'ছোট সংখ্যা আগে আসে।'],
        ],
        'en' => [
            'title' => 'Classes', 'singular' => 'Class',
            'fields' => ['name' => 'Name of the class', 'section' => 'Section', 'seats' => 'Seats', 'sort' => 'Place in the list'],
            'help' => ['seats' => 'Empty means no limit.', 'sort' => 'Small numbers come first.'],
        ],
    ],

    'examples' => [['name' => 'নমুনা পঞ্চম', 'section' => 'ক', 'seats' => 40, 'sort' => 5], ['name' => 'নমুনা শিশু', 'sort' => 1]],
];
