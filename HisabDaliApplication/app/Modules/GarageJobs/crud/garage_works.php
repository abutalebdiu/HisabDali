<?php

// M84.02 Usual work of a garage (/panel/garage_works): labour to pick from on a job card. Definition for: php artisan hisab:crud garage_works.
// Changed by hand after that (batch 47): written by Support\Works (names in use, the change log), kinds of vehicle, out of use instead of
// delete, one form view, usual names to add with one press (no price with them).

return [
    'model' => 'GarageWork',
    'table' => 'garage_works',
    'route' => 'garage_works',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M84.02',
    'permission' => 'service.garage.job',
    'menu' => false,
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true, 'help' => true],
        'price_paisa' => ['type' => 'integer', 'min' => 0, 'max' => 999999900, 'help' => true],
        'active' => ['type' => 'boolean', 'default' => true, 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'সাধারণ কাজের তালিকা',
            'singular' => 'কাজ',
            'fields' => ['name' => 'কাজের নাম', 'price_paisa' => 'মজুরি (টাকা)', 'active' => 'চালু'],
            'help' => ['name' => 'যেমন: ইঞ্জিন অয়েল বদল।', 'price_paisa' => 'আপনার নিজের দর। ঠিক না থাকলে খালি রাখুন।'],
        ],
        'en' => [
            'title' => 'Usual work',
            'singular' => 'Work',
            'fields' => ['name' => 'Name of the work', 'price_paisa' => 'Labour (taka)', 'active' => 'In use'],
            'help' => ['name' => 'For example: engine oil change.', 'price_paisa' => 'Your own price. Leave it empty when it is not fixed.'],
        ],
    ],

    'examples' => [
        ['name' => 'ইঞ্জিন অয়েল বদল'],
        ['name' => 'ব্রেক শু বদল'],
    ],
];
