<?php

// M09.03 Batch/lot and expiry, M08.02 harvest lots (SRS R1 Part 4a; page
// PG-A34 "লট", /panel/lots). Business panel, inventory area.
// Generated with: php artisan hisab:crud lots. Hand-added after generating
// (keep when regenerating): no create page — a lot is made only by a stock
// in-line through StockService (harvest, purchase, opening, adjustment) or a
// lot split; the edit page changes only expiry date, made-on date and note
// (FR-M09.03-15) with a version check, and grade and moisture of a harvest
// lot (FR-M08.02-09); list filters "expires within N days", expired, status,
// item, store; detail with balance per store, movements and "কোথায় গেল";
// lot split (FR-M08.02-10) and its reversal; alerts page (expiry and low
// stock, M09.04) and the dashboard card.

return [
    'model' => 'Lot',
    'table' => 'lots',
    'route' => 'lots',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M09.03',
    'permission' => 'core.inventory.lot',
    'order_by' => ['lot_date' => 'desc'],

    'fields' => [
        'lot_no' => ['type' => 'text', 'max' => 30, 'form' => false, 'searchable' => true],
        'item_id' => ['type' => 'relation', 'model' => 'Item', 'table' => 'items', 'label' => 'name', 'form' => false],
        'lot_date' => ['type' => 'date', 'form' => false],
        'expires_on' => ['type' => 'date', 'help' => true],
        'made_on' => ['type' => 'date', 'list' => false, 'help' => true],
        'notes' => ['type' => 'longtext', 'max' => 250, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'লট',
            'singular' => 'লট',
            'fields' => [
                'lot_no' => 'লট নম্বর',
                'item_id' => 'পণ্য',
                'lot_date' => 'লটের তারিখ',
                'expires_on' => 'মেয়াদ শেষ',
                'made_on' => 'তৈরির তারিখ',
                'notes' => 'নোট',
            ],
            'help' => [
                'expires_on' => 'প্যাকেটে লেখা মেয়াদ শেষের তারিখ।',
                'made_on' => 'প্যাকেটে লেখা তৈরির তারিখ, জানা থাকলে।',
            ],
        ],
        'en' => [
            'title' => 'Lots',
            'singular' => 'Lot',
            'fields' => [
                'lot_no' => 'Lot no.',
                'item_id' => 'Item',
                'lot_date' => 'Lot date',
                'expires_on' => 'Expiry date',
                'made_on' => 'Made on',
                'notes' => 'Note',
            ],
            'help' => [
                'expires_on' => 'The expiry date printed on the packet.',
                'made_on' => 'The date it was made, printed on the packet, if known.',
            ],
        ],
    ],
    'examples' => [
        ['lot_no' => 'CB-2508', 'lot_date' => '2026-12-02', 'expires_on' => '2026-12-31', 'made_on' => null, 'notes' => null],
        ['lot_no' => 'CB-2611', 'lot_date' => '2026-12-02', 'expires_on' => '2027-11-30', 'made_on' => '2025-11-15', 'notes' => 'নতুন চালান'],
    ],

    'menu' => false, // PanelMenu links "লট" in the stock group (reported to the lead)
];
