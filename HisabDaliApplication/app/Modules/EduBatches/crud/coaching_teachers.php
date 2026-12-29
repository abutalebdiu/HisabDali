<?php

// M74.01 Teachers of a coaching centre: a name, a mobile, a subject. Generated with: php artisan hisab:crud coaching_teachers. Changed by hand
// after that (batch 43; keep when regenerating): name and mobile are kept in the party (M10) without any role, written by Support\Teachers.

return [
    'model' => 'EduTeacher',
    'table' => 'edu_teachers',
    'route' => 'coaching_teachers',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M74.01',
    'permission' => 'education.coaching.batch',
    'menu' => false,
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'required' => true, 'max' => 80, 'searchable' => true],
        'mobile' => ['type' => 'text', 'max' => 20],
        'subject' => ['type' => 'text', 'max' => 80],
    ],

    'labels' => [
        'bn' => ['title' => 'শিক্ষক', 'singular' => 'শিক্ষক', 'fields' => ['name' => 'নাম', 'mobile' => 'মোবাইল', 'subject' => 'বিষয়']],
        'en' => ['title' => 'Teachers', 'singular' => 'Teacher', 'fields' => ['name' => 'Name', 'mobile' => 'Mobile', 'subject' => 'Subject']],
    ],

    'examples' => [
        ['name' => 'নমুনা শিক্ষক ১', 'mobile' => null, 'subject' => 'গণিত'],
        ['name' => 'নমুনা শিক্ষক ২', 'mobile' => null, 'subject' => 'ইংরেজি'],
    ],
];
