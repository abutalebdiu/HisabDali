<?php

// M09.01 / M08.03 Stores (গুদাম) of one business (SRS R1 Part 3a M09.01,
// Part 3b M08.03, page PG-A35). Business panel.
// Generated with: php artisan hisab:crud stores. Hand-added after generating
// (keep when regenerating): one main store per business (making another the
// main one clears the old mark, FR-M09.01-02); the store "বাড়ি" is made by
// itself (Stores::ensureDefault, FR-M09.01-01); archive only when not the
// main store and every balance is zero (FR-M09.01-03), restore; no delete;
// the show page lists what the store holds now and its latest harvests
// (FR-M08.03-06); an own-store may link one store building asset (FR-M09.01-04).

return [
    'model' => 'StockLocation',
    'table' => 'stock_locations',
    'route' => 'stores',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M09.01',
    'permission' => 'core.inventory.stock',
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true],
        // home বাড়ি, own_store নিজের গুদাম, rented_store ভাড়া গুদাম, cold_storage হিমাগার, field মাঠে (BR-M09.01-01). Not chosen here: transit (batch 11) and site, কাজের সাইটে, made by a contractor's project (batch 28).
        'kind' => ['type' => 'select', 'options' => ['home', 'own_store', 'rented_store', 'cold_storage', 'field'], 'required' => true, 'default' => 'home', 'help' => true],
        'address' => ['type' => 'text', 'max' => 200, 'list' => false, 'help' => true],
        'is_default' => ['type' => 'boolean', 'default' => false, 'help' => true],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
        'status' => ['type' => 'select', 'options' => ['active', 'archived'], 'form' => false, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'গুদাম',
            'singular' => 'গুদাম',
            'fields' => [
                'name' => 'গুদামের নাম',
                'kind' => 'ধরন',
                'address' => 'ঠিকানা',
                'is_default' => 'মূল গুদাম',
                'notes' => 'নোট',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'kind' => ['home' => 'বাড়ি', 'own_store' => 'নিজের গুদাম', 'rented_store' => 'ভাড়া গুদাম', 'cold_storage' => 'হিমাগার', 'field' => 'মাঠে'],
                'status' => ['active' => 'চালু', 'archived' => 'বন্ধ'],
            ],
            'help' => [
                'kind' => 'শুধু চেনার জন্য; সব ধরনের গুদামে মজুদের হিসাব একই রকম।',
                'address' => 'যেমন: হাটের পাশে, সাভার বাজার।',
                'is_default' => 'নতুন এন্ট্রিতে এই গুদাম আগে থেকে বাছা থাকবে। একটিই মূল গুদাম হয়।',
            ],
        ],
        'en' => [
            'title' => 'Stores',
            'singular' => 'Store',
            'fields' => [
                'name' => 'Store name',
                'kind' => 'Kind',
                'address' => 'Address',
                'is_default' => 'Main store',
                'notes' => 'Note',
                'status' => 'Status',
            ],
            'options' => [
                'kind' => ['home' => 'Home', 'own_store' => 'Own store', 'rented_store' => 'Rented store', 'cold_storage' => 'Cold storage', 'field' => 'In the field'],
                'status' => ['active' => 'Active', 'archived' => 'Archived'],
            ],
            'help' => [
                'kind' => 'Only a label; stock works the same in every kind of store.',
                'address' => 'For example: next to the haat, Savar bazar.',
                'is_default' => 'New entries start with this store. A business has one main store.',
            ],
        ],
    ],

    // Sample rows for the generated test (SRS BR-M09.01-02, BR-M08.03-03).
    'examples' => [
        ['name' => 'হাটের গুদাম', 'kind' => 'rented_store', 'address' => 'সাভার বাজার'],
        ['name' => 'মাঠ', 'kind' => 'field'],
    ],

    'menu' => false, // PanelMenu links "মজুদ" (panel.stock.index); stores open from there
];
