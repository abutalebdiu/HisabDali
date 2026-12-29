<?php

// M69.01 Kinds of room of a hotel. Definition for: php artisan hisab:crud hotel_room_types.
// Changed by hand after that (batch 41; keep when regenerating): written by Support\RoomTypes, the price is kept in paisa (null = nobody typed one),
// prices of certain days beside it (hotel_rates), a kind that has rooms is switched off instead of deleted.

return [
    'model' => 'HotelRoomType',
    'table' => 'hotel_room_types',
    'route' => 'hotel_room_types',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M69.01',
    'permission' => 'service.hotel.room',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'beds' => ['type' => 'text', 'max' => 80],
        'guests_fit' => ['type' => 'integer', 'min' => 1, 'max' => 100],
        'price' => ['type' => 'money', 'help' => true],
        'has' => ['type' => 'text', 'max' => 300, 'list' => false],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'default' => 0, 'list' => false],
        'is_active' => ['type' => 'boolean', 'default' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'রুমের ধরন', 'singular' => 'রুমের ধরন', 'fields' => ['name' => 'নাম (যেমন ডাবল এসি)', 'beds' => 'কী কী বেড', 'guests_fit' => 'কত জন থাকতে পারেন', 'price' => 'এক রাতের ভাড়া', 'has' => 'রুমে কী কী আছে', 'sort' => 'তালিকায় কত নম্বরে', 'is_active' => 'চালু'],
            'help' => ['price' => 'খালি রাখলে বুকিংয়ের সময় ভাড়া লিখতে হবে।']],
        'en' => ['title' => 'Kinds of room', 'singular' => 'Kind of room', 'fields' => ['name' => 'Name (for example Double AC)', 'beds' => 'Beds', 'guests_fit' => 'Guests that fit', 'price' => 'Price of one night', 'has' => 'What is in the room', 'sort' => 'Place in the list', 'is_active' => 'In use'],
            'help' => ['price' => 'If it is empty, the price is typed with each booking.']],
    ],

    'examples' => [
        ['name' => 'ডাবল এসি', 'beds' => 'ডাবল বেড ১টা', 'guests_fit' => 3, 'price' => 3000, 'has' => 'এসি, টিভি, গরম পানি', 'sort' => 1, 'is_active' => true],
        ['name' => 'সিঙ্গেল', 'beds' => 'সিঙ্গেল বেড ১টা', 'guests_fit' => 1, 'price' => 1200, 'has' => 'ফ্যান', 'sort' => 2, 'is_active' => true],
    ],
];
