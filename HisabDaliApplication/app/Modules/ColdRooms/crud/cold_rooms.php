<?php

// M61.02 The rooms of a cold storage. Generated with: php artisan hisab:crud cold_rooms.
// Changed by hand after that (batch 37; keep when regenerating): the list shows how full each room is, a room with sacks is
// not deleted, and the seasons with their rates live in the same module.

return [
    'model' => 'ColdRoom',
    'table' => 'cold_rooms',
    'route' => 'cold_rooms',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M61.02',
    'permission' => 'agri.rice_mill.storage',
    'menu' => false,
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'sacks_fit' => ['type' => 'integer', 'min' => 1, 'max' => 1000000],
        'places' => ['type' => 'text', 'max' => 300, 'list' => false],
        'note' => ['type' => 'text', 'max' => 300, 'list' => false],
        'is_active' => ['type' => 'boolean', 'default' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'হিমাগারের ঘর', 'singular' => 'ঘর', 'fields' => ['name' => 'ঘরের নাম বা নম্বর', 'sacks_fit' => 'কত বস্তা ধরে', 'places' => 'তলা ও র‍্যাক (কথায়)', 'note' => 'নোট', 'is_active' => 'চালু']],
        'en' => ['title' => 'Rooms of the storage', 'singular' => 'Room', 'fields' => ['name' => 'Name or number of the room', 'sacks_fit' => 'Sacks that fit', 'places' => 'Floors and racks (in words)', 'note' => 'Note', 'is_active' => 'In use']],
    ],

    'examples' => [
        ['name' => 'ঘর ১', 'sacks_fit' => 2000, 'places' => 'নিচতলা, দোতলা', 'is_active' => true],
        ['name' => 'ঘর ২', 'sacks_fit' => 1500, 'places' => 'র‍্যাক ক থেকে চ', 'is_active' => true],
    ],
];
