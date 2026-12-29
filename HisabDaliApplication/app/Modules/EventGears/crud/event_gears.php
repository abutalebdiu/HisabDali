<?php

// M68.05 Things of a decorator. Definition for: php artisan hisab:crud event_gears.
// Changed by hand after that (batch 41; keep when regenerating): written by Support\Gears, how many there are is the sum of a log (event_gear_counts) and is never
// typed over, each is an asset of M33 (event_gear), one that was used is put away instead of deleted.

return [
    'model' => 'EventGear',
    'table' => 'event_gears',
    'route' => 'event_gears',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M68.05',
    'permission' => 'service.events.gear',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'kind' => ['type' => 'select', 'options' => ['chair', 'table', 'pandal', 'light', 'sound', 'dishes', 'decor', 'other'], 'required' => true],
        'unit' => ['type' => 'select', 'options' => ['piece', 'set'], 'required' => true],
        'day_paisa' => ['type' => 'integer', 'min' => 0],
        'event_paisa' => ['type' => 'integer', 'min' => 0],
        'worth_paisa' => ['type' => 'integer', 'min' => 0],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'default' => 0, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'ডেকোরেটরের জিনিস', 'singular' => 'জিনিস', 'fields' => ['name' => 'জিনিসের নাম', 'kind' => 'কী ধরনের', 'unit' => 'একক', 'day_paisa' => 'এক দিনের ভাড়া', 'event_paisa' => 'পুরো অনুষ্ঠানের ভাড়া', 'worth_paisa' => 'পাওয়া না গেলে একটার দাম', 'sort' => 'তালিকায় কত নম্বরে'],
            'options' => ['kind' => ['chair' => 'চেয়ার', 'table' => 'টেবিল', 'pandal' => 'প্যান্ডেল', 'light' => 'লাইট', 'sound' => 'সাউন্ড', 'dishes' => 'বাসন', 'decor' => 'ফুলদানি ও সাজ', 'other' => 'অন্য'], 'unit' => ['piece' => 'পিস', 'set' => 'সেট']]],
        'en' => ['title' => 'Things of the decorator', 'singular' => 'Thing', 'fields' => ['name' => 'Name', 'kind' => 'Kind', 'unit' => 'Unit', 'day_paisa' => 'Rent for one day', 'event_paisa' => 'Rent for one event', 'worth_paisa' => 'Price of one when it is missing', 'sort' => 'Place in the list'],
            'options' => ['kind' => ['chair' => 'Chairs', 'table' => 'Tables', 'pandal' => 'Pandal', 'light' => 'Lights', 'sound' => 'Sound', 'dishes' => 'Dishes', 'decor' => 'Vases and decoration', 'other' => 'Other'], 'unit' => ['piece' => 'pcs', 'set' => 'sets']]],
    ],

    'examples' => [
        ['name' => 'প্লাস্টিকের চেয়ার', 'kind' => 'chair', 'unit' => 'piece', 'day_paisa' => 800, 'event_paisa' => null, 'worth_paisa' => null, 'sort' => 1],
        ['name' => 'গোল টেবিল', 'kind' => 'table', 'unit' => 'piece', 'day_paisa' => 8000, 'event_paisa' => null, 'worth_paisa' => null, 'sort' => 2],
    ],
];
