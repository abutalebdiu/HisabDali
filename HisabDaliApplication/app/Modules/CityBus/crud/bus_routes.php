<?php

// M40.03 Routes of a city bus (বাসের রুট): where it goes, how many rounds a day
// are usual, and the fares sold on it. Business panel, module M40.
// Generated with: php artisan hisab:crud bus_routes. Hand-added after
// generating (keep when regenerating): the fares (name and price of each kind
// of ticket, column "fares"), the module and permission keys of the city bus,
// a route that rounds were written on is put away (status) and not deleted.

return [
    'model' => 'BusRoute',
    'table' => 'bus_routes',
    'route' => 'bus_routes',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M40.03',
    'permission' => 'transport.city_bus',
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'unique' => true, 'searchable' => true, 'help' => true],
        'from_place' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'to_place' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'usual_rounds' => ['type' => 'integer', 'min' => 1, 'max' => 60, 'help' => true],
        'status' => ['type' => 'select', 'options' => ['active', 'retired'], 'required' => true, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বাসের রুট',
            'singular' => 'রুট',
            'fields' => ['name' => 'রুটের নাম', 'from_place' => 'কোথা থেকে', 'to_place' => 'কোথায়', 'usual_rounds' => 'দিনে সাধারণত কয় ট্রিপ', 'status' => 'অবস্থা'],
            'options' => ['status' => ['active' => 'চালু', 'retired' => 'বন্ধ']],
            'help' => ['name' => 'যেমন: ৮ নম্বর, বা গাবতলী থেকে সদরঘাট।', 'usual_rounds' => 'যাওয়া আর ফেরা মিলে এক ট্রিপ ধরুন। না জানলে খালি রাখুন।'],
        ],
        'en' => [
            'title' => 'Bus routes',
            'singular' => 'Route',
            'fields' => ['name' => 'Name of the route', 'from_place' => 'From', 'to_place' => 'To', 'usual_rounds' => 'Usual rounds a day', 'status' => 'Status'],
            'options' => ['status' => ['active' => 'In use', 'retired' => 'Not in use']],
            'help' => ['name' => 'For example: No. 8, or Gabtoli to Sadarghat.', 'usual_rounds' => 'Count there and back as one round. Leave empty if you do not know.'],
        ],
    ],

    'examples' => [
        ['name' => '৮ নম্বর', 'from_place' => 'গাবতলী', 'to_place' => 'যাত্রাবাড়ী', 'usual_rounds' => 4, 'status' => 'active'],
        ['name' => '৩ নম্বর', 'from_place' => 'এয়ারপোর্ট', 'to_place' => 'আজিমপুর', 'usual_rounds' => 5, 'status' => 'active'],
    ],
];
