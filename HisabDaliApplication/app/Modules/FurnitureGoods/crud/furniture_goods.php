<?php

// M71.02 Goods of a furniture workshop: which items (M09) are logs, sawn wood, board, hardware, polish or finished furniture. Generated with:
// php artisan hisab:crud furniture_goods. Changed by hand after that (batch 42; keep when regenerating): the item is item_id (unique), new
// ones are made by Items\Support\ItemBook in the same form, Support\FurnitureBook is the only writer, the list is by kind with what is in the
// store, and taking one off the list leaves the item as it is. The showroom, the measuring and the sawing are written by hand.

return [
    'model' => 'FurnitureGood',
    'table' => 'furniture_goods',
    'route' => 'furniture_goods',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M71',
    'permission' => 'core.inventory.item',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['log', 'wood', 'board', 'hardware', 'polish', 'made', 'other'], 'required' => true, 'default' => 'wood'],
        'species' => ['type' => 'text', 'max' => 60, 'searchable' => true],
        'size' => ['type' => 'text', 'max' => 80],
        'sheet_sqft' => ['type' => 'quantity', 'list' => false],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'কাঠ, বোর্ড ও ফার্নিচার', 'singular' => 'জিনিস', 'fields' => ['kind' => 'এটা কী', 'species' => 'কী কাঠ', 'size' => 'মাপ বা সাইজ', 'sheet_sqft' => 'এক শিটে কত বর্গফুট', 'sort' => 'তালিকায় কত নম্বরে'],
            'options' => ['kind' => ['log' => 'গোল কাঠ', 'wood' => 'চেরাই কাঠ', 'board' => 'বোর্ড', 'hardware' => 'হার্ডওয়্যার', 'polish' => 'পালিশ ও রং', 'made' => 'তৈরি ফার্নিচার', 'other' => 'অন্য']]],
        'en' => ['title' => 'Wood, board and furniture', 'singular' => 'Good', 'fields' => ['kind' => 'What it is', 'species' => 'Kind of wood', 'size' => 'Size', 'sheet_sqft' => 'Square feet of one sheet', 'sort' => 'Place on the list'],
            'options' => ['kind' => ['log' => 'Log', 'wood' => 'Sawn wood', 'board' => 'Board', 'hardware' => 'Hardware', 'polish' => 'Polish and paint', 'made' => 'Finished furniture', 'other' => 'Other']]],
    ],

    'examples' => [
        ['kind' => 'log', 'species' => 'সেগুন', 'sort' => 1],
        ['kind' => 'wood', 'species' => 'সেগুন', 'size' => '১ ইঞ্চি', 'sort' => 2],
    ],
];
