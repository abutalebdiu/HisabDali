<?php

// M57.01 The batches of a poultry farm.
// Generated with: php artisan hisab:crud poultry_flocks. Changed by hand after that (batch 35; keep when regenerating): name, days and heads
// are of the records of animals (M30.02), so a flock is taken in, finished and opened again through Support\Flocks, the list shows cards, and
// nothing is deleted. The daily sheet and the page of deaths (PoultryDaily) are written by hand: they are one page for all flocks of a day.

return [
    'model' => 'PoultryFlock',
    'table' => 'poultry_flocks',
    'route' => 'poultry_flocks',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M57.01',
    'permission' => 'agri.livestock.unit',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'use' => ['type' => 'select', 'options' => ['broiler', 'layer', 'sonali', 'duck', 'breeder', 'other'], 'required' => true],
        'bought' => ['type' => 'integer', 'min' => 1, 'max' => 1000000],
        'target_days' => ['type' => 'integer', 'min' => 1, 'max' => 2000],
        'room' => ['type' => 'text', 'max' => 80],
        'litter' => ['type' => 'text', 'max' => 80, 'list' => false],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'মুরগির ব্যাচ', 'singular' => 'ব্যাচ', 'fields' => ['use' => 'কী ধরনের', 'bought' => 'কয়টা বাচ্চা কেনা', 'target_days' => 'কত দিন বয়সে বেচবেন', 'room' => 'শেডের কোন অংশে', 'litter' => 'মেঝেতে কী বিছানো', 'note' => 'নোট'], 'options' => ['use' => ['broiler' => 'ব্রয়লার', 'layer' => 'লেয়ার', 'sonali' => 'সোনালি', 'duck' => 'হাঁস', 'breeder' => 'ব্রিডার', 'other' => 'অন্য']]],
        'en' => ['title' => 'Batches of birds', 'singular' => 'Batch', 'fields' => ['use' => 'Kind', 'bought' => 'Chicks bought', 'target_days' => 'Age at sale (days)', 'room' => 'Part of the shed', 'litter' => 'Litter', 'note' => 'Note'], 'options' => ['use' => ['broiler' => 'Broiler', 'layer' => 'Layer', 'sonali' => 'Sonali', 'duck' => 'Duck', 'breeder' => 'Breeder', 'other' => 'Other']]],
    ],

    'examples' => [
        ['use' => 'broiler', 'bought' => 1000, 'target_days' => 32],
        ['use' => 'layer', 'bought' => 500],
    ],
];
