<?php

// M75.01 Places at which a private tutor teaches. Generated with: php artisan hisab:crud tutor_tuitions. Changed by hand after that (batch 44; keep
// when regenerating): only the list started here. A place is a batch of EduBatches (house tutor) with its group, operation, times and fee, written by
// Support\Tuitions in one press together with the first student; so the form, the page of a place and the week are written by hand.

return [
    'model' => 'EduTuition',
    'table' => 'edu_batches',
    'route' => 'tutor_tuitions',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M75.01',
    'permission' => 'education.tutor.student',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'name' => ['type' => 'text', 'required' => true, 'max' => 60, 'searchable' => true],
        'starts_on' => ['type' => 'date', 'required' => true],
        'due_day' => ['type' => 'integer', 'required' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'পড়ানোর জায়গা', 'singular' => 'পড়ানোর জায়গা', 'fields' => ['name' => 'কী নামে চিনবেন', 'starts_on' => 'কবে থেকে', 'due_day' => 'বেতনের তারিখ']],
        'en' => ['title' => 'Places I teach', 'singular' => 'Place', 'fields' => ['name' => 'Name of the place', 'starts_on' => 'Since', 'due_day' => 'Fee date']],
    ],

    'examples' => [
        ['name' => 'সপ্তম শ্রেণি, গণিত', 'starts_on' => '2027-01-02', 'due_day' => 5],
        ['name' => 'নবম শ্রেণি, ইংরেজি', 'starts_on' => '2027-01-09', 'due_day' => 10],
    ],
];
