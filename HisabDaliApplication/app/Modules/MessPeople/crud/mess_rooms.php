<?php

// M54.01 Rooms of a mess (mess_rooms) with their seats. Pages /panel/mess_rooms.
// Generated with: php artisan hisab:crud mess_rooms. Changed by hand after that (batch 33; keep when regenerating): the model and the table stand
// in app/Modules/Mess, Support\Rooms is the only writer, a room is added with its seats in one go, and seats have small forms on the page of the
// room. A room somebody lived in is put away, not deleted. Only with module M54.

return [
    'model' => 'MessRoom',
    'table' => 'mess_rooms',
    'route' => 'mess_rooms',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M54.01',
    'permission' => 'home.mess.member',
    'menu' => false,
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 40, 'required' => true, 'searchable' => true, 'help' => true],
        'floor' => ['type' => 'text', 'max' => 20],
    ],

    'labels' => [
        'bn' => [
            'title' => 'রুম ও সিট', 'singular' => 'রুম',
            'fields' => ['name' => 'রুমের নাম', 'floor' => 'কত তলা'],
            'help' => ['name' => 'যেমন: রুম ১, দক্ষিণের ঘর'],
        ],
        'en' => [
            'title' => 'Rooms and seats', 'singular' => 'Room',
            'fields' => ['name' => 'Name of the room', 'floor' => 'Floor'],
            'help' => ['name' => 'For example: Room 1, south room'],
        ],
    ],

    'examples' => [
        ['name' => 'রুম ১', 'floor' => '২য় তলা'],
        ['name' => 'রুম ২', 'floor' => '২য় তলা'],
    ],
];
