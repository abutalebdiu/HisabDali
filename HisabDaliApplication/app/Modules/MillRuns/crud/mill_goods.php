<?php

// M61.01 Goods of a rice mill: which items (M09) are paddy, rice, bran, broken rice and husk. Generated with: php artisan
// hisab:crud mill_goods. Changed by hand after that (batch 37; keep when regenerating): the item is item_id (unique), new ones
// are made by Items\Support\ItemBook in the same form or all at once, Support\MillGoods is the only writer, the list shows what
// the store holds, and taking one off the list leaves the item as it is.

return [
    'model' => 'MillGood',
    'table' => 'mill_goods',
    'route' => 'mill_goods',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M61.01',
    'permission' => 'agri.rice_mill.mill',
    'menu' => false,
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['wet_paddy', 'paddy', 'rice', 'bran', 'broken', 'husk', 'other'], 'required' => true, 'default' => 'paddy'],
        'paddy_name' => ['type' => 'text', 'max' => 100, 'searchable' => true],
        'note' => ['type' => 'text', 'max' => 200, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'মিলের মাল', 'singular' => 'মাল', 'fields' => ['kind' => 'কী জিনিস', 'paddy_name' => 'ধানের জাত', 'note' => 'নোট'],
            'options' => ['kind' => ['wet_paddy' => 'ভেজা ধান', 'paddy' => 'ধান', 'rice' => 'চাল', 'bran' => 'কুঁড়া', 'broken' => 'খুদ', 'husk' => 'তুষ', 'other' => 'অন্য']]],
        'en' => ['title' => 'Goods of the mill', 'singular' => 'Goods', 'fields' => ['kind' => 'What it is', 'paddy_name' => 'Kind of paddy', 'note' => 'Note'],
            'options' => ['kind' => ['wet_paddy' => 'Wet paddy', 'paddy' => 'Paddy', 'rice' => 'Rice', 'bran' => 'Bran', 'broken' => 'Broken rice', 'husk' => 'Husk', 'other' => 'Other']]],
    ],

    'examples' => [
        ['kind' => 'paddy', 'paddy_name' => 'নমুনা জাত'],
        ['kind' => 'rice', 'paddy_name' => 'নমুনা জাত'],
    ],
];
