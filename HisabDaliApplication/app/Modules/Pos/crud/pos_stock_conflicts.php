<?php

// M14.06 Stock shortfalls of bills made offline (মজুদের গরমিল): one row per
// item that an offline bill sold beyond what the store had (pages
// /panel/pos_stock_conflicts). Batch 10 (MS5, R2). Business panel, shop
// area. Generated with: php artisan hisab:crud pos_stock_conflicts (by
// php /tmp/w/gen.php in the build box). Hand-added after generating (keep
// when regenerating): rows are written only by StockConflicts when an
// offline bill (or later an online allocation, M09.05) is posted; there is
// no create, edit or delete page; a row is settled with how it was put
// right and a note.

return [
    'model' => 'PosStockConflict',
    'table' => 'pos_stock_conflicts',
    'route' => 'pos_stock_conflicts',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M14.06',
    'permission' => 'commerce.pos.stock_conflict',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'item_id' => ['type' => 'relation', 'model' => 'Item', 'table' => 'items', 'label' => 'name', 'required' => true, 'form' => false],
        'pos_outlet_id' => ['type' => 'relation', 'model' => 'Outlet', 'table' => 'pos_outlets', 'label' => 'name', 'form' => false],
        'kind' => ['type' => 'select', 'options' => ['stock', 'online'], 'form' => false, 'default' => 'stock'],
        'status' => ['type' => 'select', 'options' => ['open', 'settled'], 'form' => false, 'default' => 'open'],
        'resolution' => ['type' => 'select', 'options' => ['adjusted', 'purchased', 'accepted'], 'required' => true],
        'note' => ['type' => 'text', 'max' => 250, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'মজুদের গরমিল',
            'singular' => 'মজুদের গরমিল',
            'fields' => ['item_id' => 'পণ্য', 'pos_outlet_id' => 'দোকান / শাখা', 'kind' => 'কেন', 'status' => 'অবস্থা', 'resolution' => 'কীভাবে ঠিক হলো', 'note' => 'নোট'],
            'options' => [
                'kind' => ['stock' => 'মজুদের চেয়ে বেশি বিক্রি', 'online' => 'অনলাইন অর্ডারের জন্য রাখা মাল বিক্রি'],
                'status' => ['open' => 'বাকি আছে', 'settled' => 'মিটেছে'],
                'resolution' => ['adjusted' => 'মজুদ ঠিক করা হয়েছে', 'purchased' => 'কেনা লেখা হয়েছে', 'accepted' => 'এভাবেই মেনে নেওয়া হলো'],
            ],
        ],
        'en' => [
            'title' => 'Stock conflicts',
            'singular' => 'Stock conflict',
            'fields' => ['item_id' => 'Item', 'pos_outlet_id' => 'Shop / branch', 'kind' => 'Why', 'status' => 'Status', 'resolution' => 'How it was settled', 'note' => 'Note'],
            'options' => [
                'kind' => ['stock' => 'Sold more than in stock', 'online' => 'Sold goods kept for online orders'],
                'status' => ['open' => 'Open', 'settled' => 'Settled'],
                'resolution' => ['adjusted' => 'Stock adjusted', 'purchased' => 'Purchase entered', 'accepted' => 'Accepted as it is'],
            ],
        ],
    ],

    'examples' => [
        ['kind' => 'stock', 'status' => 'open', 'resolution' => 'adjusted', 'note' => null],
        ['kind' => 'stock', 'status' => 'settled', 'resolution' => 'purchased', 'note' => 'গতকালের কেনা আজ লেখা হলো'],
    ],

    'menu' => false, // PanelMenu links the POS pages only when M14 is on (shared.md, batch 10)
];
