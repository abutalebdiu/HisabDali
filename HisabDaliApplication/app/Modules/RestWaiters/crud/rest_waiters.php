<?php

// M82.02 The waiters of a restaurant. Definition for: php artisan hisab:crud rest_waiters.
// Changed by hand after that (batch 46; keep when regenerating): written by Support\Waiters, may be tied to a user of the business (picked from its people),
// switched off, never deleted. No mobile and no wage: people with wages are in M79.

return [
    'model' => 'RestWaiter',
    'table' => 'rest_waiters',
    'route' => 'rest_waiters',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M82.02',
    'permission' => 'service.restaurant.menu',
    'menu' => false,
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'ওয়েটার', 'singular' => 'ওয়েটার', 'fields' => ['name' => 'নাম']],
        'en' => ['title' => 'Waiters', 'singular' => 'Waiter', 'fields' => ['name' => 'Name']],
    ],

    'examples' => [
        ['name' => 'নমুনা ওয়েটার ১'],
        ['name' => 'নমুনা ওয়েটার ২'],
    ],
];
