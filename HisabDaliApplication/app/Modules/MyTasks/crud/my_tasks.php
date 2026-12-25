<?php

// M56.03 The to-do list of a personal assistant.
// Generated with: php artisan hisab:crud my_tasks. Changed by hand after that (batch 34; keep when regenerating): title, words, list name and
// steps are one encrypted column (data_enc), Support\Tasks is the only writer, regular work follows a schedule of M41.03, and the list shows
// what is late, today, coming, without a day and done instead of a table.

return [
    'model' => 'MyTask',
    'table' => 'my_tasks',
    'route' => 'my_tasks',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M56.03',
    'permission' => 'home.assistant.task',
    'menu' => false,
    'order_by' => ['day' => 'asc'],

    'fields' => [
        'title' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true],
        'day' => ['type' => 'date'],
        'time' => ['type' => 'text', 'max' => 5],
        'remind' => ['type' => 'select', 'options' => ['at', 'hour', 'evening']],
        'priority' => ['type' => 'select', 'options' => ['plain', 'important'], 'required' => true, 'default' => 'plain'],
        'list' => ['type' => 'text', 'max' => 40, 'list' => false],
        'steps' => ['type' => 'longtext', 'max' => 1000, 'list' => false],
        'words' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'কাজের তালিকা', 'singular' => 'কাজ',
            'fields' => ['title' => 'কী করতে হবে', 'day' => 'কোন দিন', 'time' => 'কয়টায়', 'remind' => 'মনে করিয়ে দিন', 'priority' => 'কতটা জরুরি', 'list' => 'কোন তালিকায়', 'steps' => 'ধাপ', 'words' => 'নোট'],
            'options' => ['remind' => ['at' => 'ঠিক সময়ে', 'hour' => '১ ঘণ্টা আগে', 'evening' => 'আগের দিন সন্ধ্যায়'], 'priority' => ['plain' => 'সাধারণ', 'important' => 'জরুরি']]],
        'en' => ['title' => 'To-do list', 'singular' => 'Task',
            'fields' => ['title' => 'What to do', 'day' => 'Which day', 'time' => 'What time', 'remind' => 'Remind me', 'priority' => 'How important', 'list' => 'In which list', 'steps' => 'Steps', 'words' => 'Note'],
            'options' => ['remind' => ['at' => 'At the time', 'hour' => '1 hour before', 'evening' => 'The evening before'], 'priority' => ['plain' => 'Plain', 'important' => 'Important']]],
    ],

    'examples' => [
        ['title' => 'গ্যাসের লোককে ফোন', 'priority' => 'plain'],
        ['title' => 'ছাদের ট্যাংক পরিষ্কার', 'priority' => 'important'],
    ],
];
