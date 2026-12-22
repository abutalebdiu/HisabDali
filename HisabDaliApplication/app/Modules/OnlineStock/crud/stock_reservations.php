<?php

// M09.05 Reserved stock (অর্ডারের জন্য ধরে রাখা মজুদ): goods kept for one
// online order until it is handed over, cancelled or timed out (pages
// /panel/stock_reservations). Batch 11 (MS6, R2). Business panel, stock area.
// Generated with: php artisan hisab:crud stock_reservations. Hand-added after
// generating (keep when regenerating): rows are written only by Reservations
// (called by checkout and orders, M17); the page lists them and lets a
// person release one with a reason; no create, edit or delete.

return [
    'model' => 'StockReservation',
    'table' => 'stock_reservations',
    'route' => 'stock_reservations',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M09.05',
    'permission' => 'core.inventory.online',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'item_id' => ['type' => 'relation', 'model' => 'Item', 'table' => 'items', 'label' => 'name', 'required' => true, 'form' => false],
        'stock_location_id' => ['type' => 'relation', 'model' => 'StockLocation', 'table' => 'stock_locations', 'label' => 'name', 'required' => true, 'form' => false],
        'qty_base' => ['type' => 'quantity', 'required' => true, 'form' => false],
        'source_label' => ['type' => 'text', 'max' => 60, 'searchable' => true, 'form' => false],
        'status' => ['type' => 'select', 'options' => ['held', 'confirmed', 'fulfilled', 'released', 'expired'], 'form' => false, 'default' => 'held'],
        'close_reason' => ['type' => 'text', 'max' => 250],
    ],

    'labels' => [
        'bn' => [
            'title' => 'অর্ডারের জন্য ধরে রাখা মজুদ',
            'singular' => 'ধরে রাখা মজুদ',
            'fields' => ['item_id' => 'পণ্য', 'stock_location_id' => 'গুদাম', 'qty_base' => 'পরিমাণ', 'source_label' => 'অর্ডার', 'status' => 'অবস্থা', 'close_reason' => 'কারণ'],
            'options' => ['status' => ['held' => 'সাময়িক ধরা', 'confirmed' => 'অর্ডার পাকা', 'fulfilled' => 'মাল গেছে', 'released' => 'ছেড়ে দেওয়া', 'expired' => 'সময় শেষ']],
        ],
        'en' => [
            'title' => 'Stock kept for orders',
            'singular' => 'Reserved stock',
            'fields' => ['item_id' => 'Item', 'stock_location_id' => 'Store', 'qty_base' => 'Quantity', 'source_label' => 'Order', 'status' => 'Status', 'close_reason' => 'Reason'],
            'options' => ['status' => ['held' => 'Held', 'confirmed' => 'Confirmed', 'fulfilled' => 'Goods gone out', 'released' => 'Released', 'expired' => 'Timed out']],
        ],
    ],

    'examples' => [
        ['qty_base' => '2', 'source_label' => 'ORD-26-00012', 'status' => 'held', 'close_reason' => null],
        ['qty_base' => '1.5', 'source_label' => 'ORD-26-00009', 'status' => 'released', 'close_reason' => 'ক্রেতা অর্ডার বাতিল করেছেন'],
    ],

    'menu' => false, // a tab of the online stock pages
];
