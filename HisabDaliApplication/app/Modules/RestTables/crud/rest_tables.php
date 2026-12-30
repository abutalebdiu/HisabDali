<?php

// M82.02 The tables of a restaurant. Definition for: php artisan hisab:crud rest_tables.
// Changed by hand after that (batch 46; keep when regenerating): written by Support\Tables, several at one press, the same number only once in a place,
// a table with an open order is not switched off, never deleted.

return [
    'model' => 'RestTable',
    'table' => 'rest_tables',
    'route' => 'rest_tables',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M82.02',
    'permission' => 'service.restaurant.menu',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 40, 'required' => true, 'searchable' => true],
        'place' => ['type' => 'text', 'max' => 60],
        'seats' => ['type' => 'integer', 'min' => 1, 'max' => 200],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'টেবিল', 'singular' => 'টেবিল', 'fields' => ['name' => 'টেবিলের নম্বর বা নাম', 'place' => 'কোথায়', 'seats' => 'কত জন বসে', 'sort' => 'সাজানোর ক্রম']],
        'en' => ['title' => 'Tables', 'singular' => 'Table', 'fields' => ['name' => 'Number or name of the table', 'place' => 'Where', 'seats' => 'Seats', 'sort' => 'Order in lists']],
    ],

    'examples' => [
        ['name' => '১', 'place' => 'নিচতলা', 'seats' => 4, 'sort' => 1],
        ['name' => '২', 'place' => 'নিচতলা', 'seats' => 6, 'sort' => 2],
    ],
];
