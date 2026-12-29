<?php

// M76.01 Patients of a chamber (/panel/chamber_patients). Definition for: php artisan hisab:crud chamber_patients. Changed by hand after that
// (batch 44; keep when regenerating): name and mobile are encrypted in one column and only there while the gate is open (PatientGate), the
// search is posted and reads in PHP, everybody is written with his consent, and nobody is deleted: his name is taken off. No other field may
// ever be added: that somebody comes to a doctor is health data already.

return [
    'model' => 'ChamberPatient',
    'table' => 'chamber_patients',
    'route' => 'chamber_patients',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M76.01',
    'permission' => 'health.chamber.patient',
    'menu' => false,
    'order_by' => ['last_on' => 'desc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 80, 'required' => true, 'list' => true, 'searchable' => true],
        'mobile' => ['type' => 'mobile', 'list' => true, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'রোগীর তালিকা', 'singular' => 'রোগী', 'fields' => ['name' => 'রোগীর নাম', 'mobile' => 'মোবাইল']],
        'en' => ['title' => 'List of patients', 'singular' => 'Patient', 'fields' => ['name' => 'Name of the patient', 'mobile' => 'Mobile']],
    ],

    'examples' => [['name' => 'নমুনা রোগী এক', 'mobile' => '01700000001'], ['name' => 'নমুনা রোগী দুই', 'mobile' => '01700000002']],
];
