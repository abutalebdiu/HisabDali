<?php

// M58.01 The cows, heifers, calves and bulls of a dairy farm.
// Generated with: php artisan hisab:crud dairy_cows. Changed by hand after that (batch 35; keep when regenerating): the animal itself is
// livestock_units (M30.02) through Support\Cows, the list is cards by group, a calf and buying have fields of their own, and the page of a
// cow, leaving, pictures and papers are written by hand.

return [
    'model' => 'DairyCow',
    'table' => 'dairy_cows',
    'route' => 'dairy_cows',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M58.01',
    'permission' => 'agri.livestock.unit',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'stage' => ['type' => 'select', 'options' => ['milking', 'dry', 'heifer', 'calf', 'bull']],
        'in_milk_since' => ['type' => 'date'],
        'dry_since' => ['type' => 'date'],
        'calvings_before' => ['type' => 'integer', 'min' => 0, 'max' => 20],
        'father' => ['type' => 'text', 'max' => 120, 'searchable' => true],
        'birth_kg' => ['type' => 'quantity', 'max' => 100],
    ],

    'labels' => [
        'bn' => ['title' => 'গরু', 'singular' => 'গরু', 'fields' => ['stage' => 'দল', 'in_milk_since' => 'কবে থেকে দুধ দেয়', 'dry_since' => 'কবে দুধ বন্ধ', 'calvings_before' => 'আগে কতবার বাচ্চা দিয়েছে', 'father' => 'বাবা (ষাঁড় বা বীজ)', 'birth_kg' => 'জন্মের ওজন (কেজি)'],
            'options' => ['stage' => ['milking' => 'দুধ দেয়', 'dry' => 'শুকনা', 'heifer' => 'বকনা', 'calf' => 'বাছুর', 'bull' => 'ষাঁড়']]],
        'en' => ['title' => 'Cows', 'singular' => 'Cow', 'fields' => ['stage' => 'Group', 'in_milk_since' => 'In milk since', 'dry_since' => 'Dry since', 'calvings_before' => 'Calvings before', 'father' => 'Father (bull or straw)', 'birth_kg' => 'Weight at birth (kg)'],
            'options' => ['stage' => ['milking' => 'In milk', 'dry' => 'Dry', 'heifer' => 'Heifer', 'calf' => 'Calf', 'bull' => 'Bull']]],
    ],

    'examples' => [
        ['stage' => 'milking', 'calvings_before' => 2],
        ['stage' => 'dry', 'calvings_before' => 1],
    ],
];
