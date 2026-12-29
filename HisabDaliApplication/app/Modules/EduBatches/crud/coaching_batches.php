<?php

// M74.01 Batches of a coaching centre. Generated with: php artisan hisab:crud coaching_batches. Changed by hand after that (batch 43; keep when
// regenerating): only the list and the form started here. A batch is a group (edu_groups, module EduStudents) and an operation
// (coaching_batch) with states: written by Support\Batches. The page of a batch, the week and today are written by hand.

return [
    'model' => 'EduBatch',
    'table' => 'edu_batches',
    'route' => 'coaching_batches',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M74.01',
    'permission' => 'education.coaching.batch',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'name' => ['type' => 'text', 'required' => true, 'max' => 60, 'searchable' => true],
        'subject' => ['type' => 'text', 'max' => 80],
        'starts_on' => ['type' => 'date', 'required' => true],
        'ends_on' => ['type' => 'date'],
        'seats' => ['type' => 'integer'],
    ],

    'labels' => [
        'bn' => ['title' => 'ব্যাচ', 'singular' => 'ব্যাচ', 'fields' => ['name' => 'ব্যাচের নাম', 'subject' => 'বিষয় বা ক্লাস', 'starts_on' => 'কবে শুরু', 'ends_on' => 'কবে শেষ হবে (আন্দাজ)', 'seats' => 'কতজনের জায়গা']],
        'en' => ['title' => 'Batches', 'singular' => 'Batch', 'fields' => ['name' => 'Name of the batch', 'subject' => 'Subject or class', 'starts_on' => 'Starts on', 'ends_on' => 'Ends about', 'seats' => 'Seats']],
    ],

    'examples' => [
        ['name' => 'SSC ২০২৭ গণিত', 'subject' => 'গণিত', 'starts_on' => '2027-01-02', 'ends_on' => '2027-12-31', 'seats' => 30],
        ['name' => 'HSC ইংরেজি (শুক্রবার)', 'subject' => 'ইংরেজি', 'starts_on' => '2027-01-08', 'ends_on' => null, 'seats' => 25],
    ],
];
