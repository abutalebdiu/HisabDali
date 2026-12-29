<?php

// M73.02, M74.02 The fees a school, madrasa or coaching centre has. Definition for: php artisan hisab:crud edu_fee_heads.
// Changed by hand after that (batch 43; keep when regenerating): one set of pages under two route groups (EduStudents\Support\Houses),
// written by Support\Heads with the sum of a month for every class on the same form; no page of its own, never deleted once asked for.

return [
    'model' => 'EduFeeHead',
    'table' => 'edu_fee_heads',
    'route' => 'edu_fee_heads',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M73.02',
    'permission' => 'education.school.fee',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 60, 'required' => true, 'list' => true, 'searchable' => true, 'help' => true],
        'kind' => ['type' => 'select', 'options' => ['monthly', 'admission', 'exam', 'other'], 'required' => true, 'default' => 'monthly', 'list' => true],
        'for_all' => ['type' => 'boolean', 'default' => true, 'help' => true],
        'state' => ['type' => 'select', 'options' => ['active', 'off'], 'required' => true, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ফি নির্ধারণ',
            'singular' => 'ফি',
            'fields' => ['name' => 'ফি-র নাম', 'kind' => 'কেমন ফি', 'for_all' => 'সব ছাত্রের জন্য', 'state' => 'অবস্থা'],
            'options' => ['kind' => ['monthly' => 'প্রতি মাসে', 'admission' => 'ভর্তির সময়', 'exam' => 'পরীক্ষার ফি', 'other' => 'অন্য ফি'], 'state' => ['active' => 'চালু', 'off' => 'বন্ধ']],
            'help' => ['name' => 'যেমন মাসিক বেতন, আবাসিক খাবার, ভর্তি ফি, বার্ষিক পরীক্ষা', 'for_all' => 'টিক তুলে দিলে শুধু সেই ছাত্রদের বসে, যাদের পাতায় এই ফি লিখে দেওয়া আছে।'],
        ],
        'en' => [
            'title' => 'Fees',
            'singular' => 'Fee',
            'fields' => ['name' => 'Name of the fee', 'kind' => 'Kind of fee', 'for_all' => 'For all students', 'state' => 'State'],
            'options' => ['kind' => ['monthly' => 'Every month', 'admission' => 'At admission', 'exam' => 'Exam fee', 'other' => 'Other fee'], 'state' => ['active' => 'In use', 'off' => 'Off']],
            'help' => ['name' => 'Such as monthly fee, boarding meals, admission fee, yearly exam', 'for_all' => 'Without the tick it is asked only of students on whose page it is written.'],
        ],
    ],

    'examples' => [
        ['name' => 'মাসিক বেতন', 'kind' => 'monthly', 'for_all' => true],
        ['name' => 'ভর্তি ফি', 'kind' => 'admission', 'for_all' => true],
    ],
];
