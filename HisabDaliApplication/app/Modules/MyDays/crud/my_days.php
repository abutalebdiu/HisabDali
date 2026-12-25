<?php

// M56.04 Birthdays and special days.
// Generated with: php artisan hisab:crud my_days. Changed by hand after that (batch 34; keep when regenerating): name, year and words are
// encrypted, Support\Days is the only writer, and the list stands in the order the days come.

return [
    'model' => 'MyDay',
    'table' => 'my_days',
    'route' => 'my_days',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M56.04',
    'permission' => 'home.assistant.day',
    'menu' => false,
    'order_by' => ['month' => 'asc', 'day' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['birthday', 'wedding', 'death', 'other'], 'required' => true, 'default' => 'birthday'],
        'name' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'day' => ['type' => 'integer', 'min' => 1, 'max' => 31, 'required' => true],
        'month' => ['type' => 'integer', 'min' => 1, 'max' => 12, 'required' => true],
        'year' => ['type' => 'integer', 'min' => 1900, 'max' => 2100, 'list' => false],
        'words' => ['type' => 'longtext', 'max' => 300, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'জন্মদিন ও বিশেষ দিন', 'singular' => 'বিশেষ দিন',
            'fields' => ['kind' => 'কী দিন', 'name' => 'কার বা কীসের দিন', 'day' => 'তারিখ', 'month' => 'মাস', 'year' => 'সাল', 'words' => 'নোট'],
            'options' => ['kind' => ['birthday' => 'জন্মদিন', 'wedding' => 'বিয়ের দিন', 'death' => 'মৃত্যুর দিন', 'other' => 'অন্য দিন']]],
        'en' => ['title' => 'Birthdays and special days', 'singular' => 'Special day',
            'fields' => ['kind' => 'What day', 'name' => 'Whose day, or what', 'day' => 'Day', 'month' => 'Month', 'year' => 'Year', 'words' => 'Note'],
            'options' => ['kind' => ['birthday' => 'Birthday', 'wedding' => 'Wedding day', 'death' => 'Day of a death', 'other' => 'Another day']]],
    ],

    'examples' => [
        ['kind' => 'birthday', 'name' => 'নমুনা', 'day' => 5, 'month' => 3],
        ['kind' => 'wedding', 'name' => 'নমুনা দিন', 'day' => 9, 'month' => 11],
    ],
];
