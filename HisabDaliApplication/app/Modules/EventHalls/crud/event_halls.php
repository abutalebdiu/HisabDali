<?php

// M68.01 The halls of a community centre. Definition for: php artisan hisab:crud event_halls.
// Changed by hand after that (batch 40; keep when regenerating): written by Support\Halls, rent typed for each shift beside it (event_hall_rents),
// a hall with a booking is switched off instead of deleted. "At the customer's own place" is a built-in choice (Halls::OUTSIDE), never a row.

return [
    'model' => 'EventHall',
    'table' => 'event_halls',
    'route' => 'event_halls',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M68.01',
    'permission' => 'service.events.package',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'guests_fit' => ['type' => 'integer', 'min' => 1, 'max' => 100000],
        'note' => ['type' => 'text', 'max' => 300, 'list' => false],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'default' => 0, 'list' => false],
        'is_active' => ['type' => 'boolean', 'default' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'হল ও শিফট', 'singular' => 'হল', 'fields' => ['name' => 'হলের নাম', 'guests_fit' => 'কত অতিথি ধরে', 'note' => 'কথায় (লিফট, পার্কিং…)', 'sort' => 'তালিকায় কত নম্বরে', 'is_active' => 'চালু']],
        'en' => ['title' => 'Halls and shifts', 'singular' => 'Hall', 'fields' => ['name' => 'Name of the hall', 'guests_fit' => 'Guests that fit', 'note' => 'In words (lift, parking…)', 'sort' => 'Place in the list', 'is_active' => 'In use']],
    ],

    'examples' => [
        ['name' => 'নিচতলার হল', 'guests_fit' => 300, 'note' => 'গাড়ি রাখার জায়গা আছে', 'sort' => 1, 'is_active' => true],
        ['name' => 'দোতলার হল', 'guests_fit' => 500, 'note' => 'লিফট আছে', 'sort' => 2, 'is_active' => true],
    ],
];
