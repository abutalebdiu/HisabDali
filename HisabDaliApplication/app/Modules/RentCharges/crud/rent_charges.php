<?php

// M55.04 How electricity, gas, water and the like of a unit are charged to who lives there.
// Generated with: php artisan hisab:crud rent_charges. Changed by hand after that (batch 34; keep when regenerating): sum and words are
// encrypted, a meter is one of M13.14, a charge is ended by a last month and the next one follows it, the list is a grid by house, and
// Support\Charges is the only writer.

return [
    'model' => 'RentCharge',
    'table' => 'rent_charges',
    'route' => 'rent_charges',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M55.04',
    'permission' => 'home.rent.bill',
    'menu' => false,
    'order_by' => ['kind' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['power', 'gas', 'water', 'service', 'internet', 'garbage', 'other'], 'required' => true, 'default' => 'power'],
        'way' => ['type' => 'select', 'options' => ['fixed', 'meter', 'typed', 'self'], 'required' => true, 'default' => 'fixed'],
        'split' => ['type' => 'select', 'options' => ['alike', 'people', 'each'], 'required' => true, 'default' => 'alike', 'list' => false],
        'from_month' => ['type' => 'text', 'max' => 7, 'required' => true],
        'words' => ['type' => 'text', 'max' => 120, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'বিদ্যুৎ, গ্যাস ও পানির বিল', 'singular' => 'বিলের নিয়ম',
            'fields' => ['kind' => 'কিসের বিল', 'way' => 'কীভাবে নেন', 'split' => 'কয়েকজন থাকলে', 'from_month' => 'কোন মাস থেকে', 'words' => 'কী নামে বিলে থাকবে'],
            'options' => ['kind' => ['power' => 'বিদ্যুৎ', 'gas' => 'গ্যাস', 'water' => 'পানি', 'service' => 'সার্ভিস চার্জ', 'internet' => 'ইন্টারনেট', 'garbage' => 'ময়লা', 'other' => 'অন্য কিছু'], 'way' => ['fixed' => 'মাসে একই টাকা', 'meter' => 'সাব-মিটার দেখে', 'typed' => 'প্রতি মাসে টাকা লিখব', 'self' => 'ভাড়াটিয়া নিজে দেন'], 'split' => ['alike' => 'সবার সমান ভাগ', 'people' => 'মাথা গুনে ভাগ', 'each' => 'প্রত্যেকে পুরোটা']]],
        'en' => ['title' => 'Electricity, gas and water', 'singular' => 'Charge',
            'fields' => ['kind' => 'What for', 'way' => 'How you take it', 'split' => 'When several live there', 'from_month' => 'From which month', 'words' => 'Its name on the bill'],
            'options' => ['kind' => ['power' => 'Electricity', 'gas' => 'Gas', 'water' => 'Water', 'service' => 'Service charge', 'internet' => 'Internet', 'garbage' => 'Garbage', 'other' => 'Something else'], 'way' => ['fixed' => 'The same sum each month', 'meter' => 'By a sub-meter', 'typed' => 'I type the sum each month', 'self' => 'The tenant pays the office directly'], 'split' => ['alike' => 'The same for everybody', 'people' => 'By number of people', 'each' => 'Each pays the whole']]],
    ],

    'examples' => [
        ['kind' => 'power', 'way' => 'meter', 'split' => 'alike', 'from_month' => '2026-12'],
        ['kind' => 'water', 'way' => 'fixed', 'split' => 'alike', 'from_month' => '2026-12'],
    ],
];
