<?php

// M77.03 Doctors whose name stands on a bill of a diagnostic centre as the one who sent the patient. Definition for: php artisan hisab:crud
// diag_referrers. Changed by hand after that (batch 45; keep when regenerating): the doctor hangs on a party (party_id, unique) whose mobile
// stays there, Support\Referrers is the only writer, out of use instead of deleted once a bill names him, and rates and money stand on pages of
// their own that are there only while ReferralGate is open.

return [
    'model' => 'DiagReferrer',
    'table' => 'diag_referrers',
    'route' => 'diag_referrers',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M77.03',
    'permission' => 'health.diagnostic.referrer',
    'menu' => false,
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true, 'help' => true],
        'state' => ['type' => 'select', 'options' => ['active', 'off'], 'required' => true, 'default' => 'active', 'filter' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'রেফার করা ডাক্তার', 'singular' => 'ডাক্তার', 'fields' => ['name' => 'বিলে যে নাম থাকবে', 'state' => 'অবস্থা'], 'options' => ['state' => ['active' => 'চালু', 'off' => 'বন্ধ']], 'help' => ['name' => 'যেমন: ডা. নমুনা আহমেদ']],
        'en' => ['title' => 'Referring doctors', 'singular' => 'Doctor', 'fields' => ['name' => 'Name as it stands on a bill', 'state' => 'State'], 'options' => ['state' => ['active' => 'In use', 'off' => 'Out of use']], 'help' => ['name' => 'For example: Dr. Sample Ahmed']],
    ],

    'examples' => [['name' => 'ডা. নমুনা এক', 'state' => 'active'], ['name' => 'ডা. নমুনা দুই', 'state' => 'off']],
];
