<?php

// M56.02 The papers of a person and their last days.
// Generated with: php artisan hisab:crud my_papers. Changed by hand after that (batch 34; keep when regenerating): whose it is, the words and the
// number are encrypted, Support\Papers is the only writer, the pictures go through M34 (DocumentStore, sealed), and what is over stands first.

return [
    'model' => 'MyPaper',
    'table' => 'my_papers',
    'route' => 'my_papers',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M56.02',
    'permission' => 'home.assistant.paper',
    'menu' => false,
    'order_by' => ['expires_on' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['nid', 'passport', 'driving_license', 'insurance', 'vehicle', 'birth_certificate', 'trade_license', 'tin', 'visa', 'other'], 'required' => true, 'default' => 'nid'],
        'whose' => ['type' => 'text', 'max' => 60, 'searchable' => true],
        'expires_on' => ['type' => 'date'],
        'number' => ['type' => 'text', 'max' => 40, 'list' => false],
        'words' => ['type' => 'longtext', 'max' => 300, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'কাগজ ও মেয়াদ', 'singular' => 'কাগজ',
            'fields' => ['kind' => 'কোন কাগজ', 'whose' => 'কার কাগজ', 'expires_on' => 'মেয়াদ শেষ', 'number' => 'নম্বর', 'words' => 'নোট'],
            'options' => ['kind' => ['nid' => 'NID', 'passport' => 'পাসপোর্ট', 'driving_license' => 'ড্রাইভিং লাইসেন্স', 'insurance' => 'বীমা', 'vehicle' => 'গাড়ির কাগজ', 'birth_certificate' => 'জন্ম নিবন্ধন', 'trade_license' => 'ট্রেড লাইসেন্স', 'tin' => 'TIN সনদ', 'visa' => 'ভিসা', 'other' => 'অন্য কাগজ']]],
        'en' => ['title' => 'Papers and last days', 'singular' => 'Paper',
            'fields' => ['kind' => 'Which paper', 'whose' => 'Whose paper', 'expires_on' => 'Last day', 'number' => 'Number', 'words' => 'Note'],
            'options' => ['kind' => ['nid' => 'NID', 'passport' => 'Passport', 'driving_license' => 'Driving licence', 'insurance' => 'Insurance', 'vehicle' => 'Vehicle papers', 'birth_certificate' => 'Birth certificate', 'trade_license' => 'Trade licence', 'tin' => 'TIN certificate', 'visa' => 'Visa', 'other' => 'Another paper']]],
    ],

    'examples' => [
        ['kind' => 'passport', 'expires_on' => '2027-06-30'],
        ['kind' => 'nid', 'whose' => 'নমুনা'],
    ],
];
