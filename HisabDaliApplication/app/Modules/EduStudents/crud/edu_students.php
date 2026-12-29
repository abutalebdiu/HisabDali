<?php

// M73.01, M74.02 Students of a school (/panel/school_students) and of a coaching centre (/panel/coaching_students). Definition for:
// php artisan hisab:crud edu_students. Changed by hand after that (batch 43; keep when regenerating): the house comes from the route, the name is
// encrypted (search in PHP), the guardian is a party, the forms of admission, moving, leaving and consent are written by hand, nobody is deleted.

return [
    'model' => 'EduStudent',
    'table' => 'edu_students',
    'route' => 'edu_students',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M73.01',
    'permission' => 'education.school.student',
    'menu' => false,
    'order_by' => ['number' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 100, 'required' => true, 'list' => true, 'searchable' => true],
        'relation' => ['type' => 'select', 'options' => ['father', 'mother', 'guardian', 'self'], 'required' => true, 'default' => 'father'],
        'admitted_on' => ['type' => 'date', 'required' => true, 'list' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'ছাত্রছাত্রী', 'singular' => 'ছাত্র', 'fields' => ['name' => 'ছাত্রের নাম', 'relation' => 'অভিভাবক কে হন', 'admitted_on' => 'ভর্তির দিন'],
            'options' => ['relation' => ['father' => 'বাবা', 'mother' => 'মা', 'guardian' => 'অন্য অভিভাবক', 'self' => 'নিজেই']]],
        'en' => ['title' => 'Students', 'singular' => 'Student', 'fields' => ['name' => 'Name of the student', 'relation' => 'The guardian is', 'admitted_on' => 'Day of admission'],
            'options' => ['relation' => ['father' => 'Father', 'mother' => 'Mother', 'guardian' => 'Another guardian', 'self' => 'The student himself']]],
    ],

    'examples' => [['name' => 'নমুনা রাফি', 'relation' => 'father', 'admitted_on' => '2027-01-01'], ['name' => 'নমুনা মিতু', 'relation' => 'mother', 'admitted_on' => '2027-01-02']],
];
