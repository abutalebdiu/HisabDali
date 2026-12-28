<?php

// M66.02 Quick keys of the counter: a button puts one piece of a small good on the bill. Generated with: php artisan hisab:crud small_keys.
// Changed by hand after that (batch 39; keep when regenerating): item_id, unit_id and location_id with their foreign keys, one key for one
// good, unit and outlet (Support\SmallKeys is the only writer), the pages stand under /panel/small_goods/keys.

return [
    'model' => 'SmallKey',
    'table' => 'small_keys',
    'route' => 'small_keys',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M66.02',
    'permission' => 'core.inventory.item',
    'menu' => false,
    'order_by' => ['place' => 'asc'],

    'fields' => [
        'label' => ['type' => 'text', 'max' => 30, 'searchable' => true],
        'colour' => ['type' => 'select', 'options' => ['gray', 'green', 'blue', 'amber', 'rose', 'violet'], 'required' => true, 'default' => 'gray'],
        'place' => ['type' => 'integer', 'min' => 1, 'max' => 999, 'required' => true, 'default' => 1],
    ],

    'labels' => [
        'bn' => ['title' => 'এক চাপের বোতাম', 'singular' => 'বোতাম', 'fields' => ['label' => 'বোতামে কী লেখা থাকবে', 'colour' => 'রং', 'place' => 'কত নম্বরে'],
            'options' => ['colour' => ['gray' => 'ধূসর', 'green' => 'সবুজ', 'blue' => 'নীল', 'amber' => 'হলুদ', 'rose' => 'লালচে', 'violet' => 'বেগুনি']]],
        'en' => ['title' => 'Quick keys', 'singular' => 'Quick key', 'fields' => ['label' => 'Words on the button', 'colour' => 'Colour', 'place' => 'Place'],
            'options' => ['colour' => ['gray' => 'Grey', 'green' => 'Green', 'blue' => 'Blue', 'amber' => 'Yellow', 'rose' => 'Red', 'violet' => 'Violet']]],
    ],

    'examples' => [
        ['label' => 'কলম', 'colour' => 'blue', 'place' => 1],
        ['label' => 'খাতা', 'colour' => 'green', 'place' => 2],
    ],
];
