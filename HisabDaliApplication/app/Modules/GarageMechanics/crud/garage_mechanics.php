<?php

// M84.04 Mechanics of a garage. Definition for: php artisan hisab:crud garage_mechanics.
// Changed by hand after that (batch 47; keep when regenerating): the login (user_id) and the person of the books (party_id: staff out of HR, or a
// supplier who works by the job) are picked, written by Support\Mechanics, his page shows his work and commission of a month.

return [
    'model' => 'GarageMechanic',
    'table' => 'garage_mechanics',
    'route' => 'garage_mechanics',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M84.04',
    'permission' => 'service.garage.wage',
    'menu' => false,
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 80, 'required' => true, 'list' => true, 'searchable' => true],
        'kind' => ['type' => 'select', 'options' => ['staff', 'contract'], 'default' => 'staff', 'required' => true, 'list' => true, 'help' => true],
        'is_active' => ['type' => 'boolean', 'default' => true, 'list' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'মেকানিক',
            'singular' => 'মেকানিক',
            'fields' => ['name' => 'নাম', 'kind' => 'কীভাবে কাজ করেন', 'is_active' => 'এখনও কাজ করেন'],
            'options' => ['kind' => ['staff' => 'গ্যারেজের লোক', 'contract' => 'কাজ ধরে চুক্তিতে (ওস্তাদ)']],
            'help' => ['kind' => 'যিনি নিজে কাজ ধরে নেন আর কাজ অনুযায়ী টাকা পান, তাঁর জন্য চুক্তি বাছুন।'],
        ],
        'en' => [
            'title' => 'Mechanics',
            'singular' => 'Mechanic',
            'fields' => ['name' => 'Name', 'kind' => 'How he works', 'is_active' => 'Still works here'],
            'options' => ['kind' => ['staff' => 'Works for the garage', 'contract' => 'Takes work by the job (contract)']],
            'help' => ['kind' => 'Choose contract for somebody who takes on work himself and is paid by the job.'],
        ],
    ],

    'examples' => [
        ['name' => 'নমুনা মেকানিক', 'kind' => 'staff', 'is_active' => true],
        ['name' => 'নমুনা ওস্তাদ', 'kind' => 'contract', 'is_active' => true],
    ],
];
