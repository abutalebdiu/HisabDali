<?php

// M09.05 Online allotment (অনলাইনে ছাড়া মজুদ): how much of an item in one
// store the owner gives to online sale (pages /panel/online_allotments).
// Batch 11 (MS6, R2). Business panel, stock area. Generated with: php artisan
// hisab:crud online_allotments. Hand-added after generating (keep when
// regenerating): one list with quick edit of many items instead of create,
// edit and delete pages; every figure comes from OnlineStock, every change
// goes through Allotments (stock rows locked, open stock checked, audit).

return [
    'model' => 'OnlineAllotment',
    'table' => 'online_allotments',
    'route' => 'online_allotments',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M09.05',
    'permission' => 'core.inventory.online',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'item_id' => ['type' => 'relation', 'model' => 'Item', 'table' => 'items', 'label' => 'name', 'required' => true, 'editable' => false],
        'stock_location_id' => ['type' => 'relation', 'model' => 'StockLocation', 'table' => 'stock_locations', 'label' => 'name', 'required' => true, 'editable' => false],
        'mode' => ['type' => 'select', 'options' => ['off', 'fixed', 'shared'], 'required' => true, 'default' => 'off'],
        'qty_base' => ['type' => 'quantity'],
        'safety_qty' => ['type' => 'quantity'],
        'note' => ['type' => 'text', 'max' => 120, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'অনলাইনের মজুদ',
            'singular' => 'অনলাইনের মজুদ',
            'fields' => ['item_id' => 'পণ্য', 'stock_location_id' => 'গুদাম', 'mode' => 'অনলাইনে কতটুকু', 'qty_base' => 'অনলাইনের জন্য পরিমাণ', 'safety_qty' => 'দোকানের জন্য হাতে রাখা', 'note' => 'শেষ বদল'],
            'options' => ['mode' => ['off' => 'অনলাইনে নয়', 'fixed' => 'নির্দিষ্ট পরিমাণ', 'shared' => 'খোলা মজুদের সবটাই']],
        ],
        'en' => [
            'title' => 'Online stock',
            'singular' => 'Online stock',
            'fields' => ['item_id' => 'Item', 'stock_location_id' => 'Store', 'mode' => 'How much online', 'qty_base' => 'Quantity for online', 'safety_qty' => 'Kept back for the shop', 'note' => 'Last change'],
            'options' => ['mode' => ['off' => 'Not online', 'fixed' => 'A set quantity', 'shared' => 'All open stock']],
        ],
    ],

    'examples' => [
        ['mode' => 'fixed', 'qty_base' => '50', 'safety_qty' => '0'],
        ['mode' => 'shared', 'qty_base' => '0', 'safety_qty' => '10'],
    ],

    'menu' => false, // PanelMenu links it in the stock menus (wiring C.md, batch 11)
];
