<?php

// M69.01 The rooms of a hotel. Definition for: php artisan hisab:crud hotel_rooms.
// Changed by hand after that (batch 41; keep when regenerating): written by Support\Rooms, each room is an asset hotel_room of M33, the kind is picked
// (type_id), several rooms at one press, cleaning and days it is shut on pages of their own; a room is put away, never deleted.

return [
    'model' => 'HotelRoom',
    'table' => 'hotel_rooms',
    'route' => 'hotel_rooms',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M69.01',
    'permission' => 'service.hotel.room',
    'menu' => false,
    'order_by' => ['number' => 'asc'],

    'fields' => [
        'number' => ['type' => 'text', 'max' => 20, 'required' => true, 'searchable' => true],
        'floor' => ['type' => 'text', 'max' => 40],
        'note' => ['type' => 'text', 'max' => 300, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'রুম', 'singular' => 'রুম', 'fields' => ['number' => 'রুম নম্বর', 'floor' => 'কোন তলায়', 'note' => 'নোট']],
        'en' => ['title' => 'Rooms', 'singular' => 'Room', 'fields' => ['number' => 'Room number', 'floor' => 'Floor', 'note' => 'Note']],
    ],

    'examples' => [
        ['number' => '১০১', 'floor' => '১ম তলা', 'note' => null],
        ['number' => '১০২', 'floor' => '১ম তলা', 'note' => 'সাগরের দিকে'],
    ],
];
