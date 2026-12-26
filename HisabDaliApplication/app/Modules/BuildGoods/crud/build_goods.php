<?php

// M64.01 Rod, cement, bricks and other building materials: what a shop has to know of an item of M09 beside the item.
// Generated with: php artisan hisab:crud build_goods. Changed by hand after that (batch 38; keep when regenerating): one row beside one
// item (item_id unique), the item is made in the same form by Items\Support\ItemBook, its units are ordinary factors written by
// Support\BuildUnits, Support\BuildBook is the only writer, and a page is addressed by the item.

return [
    'model' => 'BuildGood',
    'table' => 'build_goods',
    'route' => 'build_goods',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M64.01',
    'permission' => 'core.inventory.item',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['rod', 'cement', 'brick', 'sand', 'stone', 'tile', 'tin', 'pipe', 'wood', 'paint', 'other'], 'required' => true, 'default' => 'rod', 'filter' => true],
        'size' => ['type' => 'text', 'max' => 40, 'searchable' => true],
        'brand' => ['type' => 'text', 'max' => 60, 'searchable' => true],
        'kg_metre' => ['type' => 'quantity', 'list' => false],
        'kg_bag' => ['type' => 'quantity', 'list' => false],
        'feet_piece' => ['type' => 'quantity', 'list' => false],
        'sqft_piece' => ['type' => 'quantity', 'list' => false],
        'pieces_box' => ['type' => 'integer', 'list' => false],
        'pieces_bundle' => ['type' => 'integer', 'list' => false],
        'note' => ['type' => 'text', 'max' => 200, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'টন, বস্তা, হাজার ও ফুট', 'singular' => 'মাল', 'fields' => ['kind' => 'কী মাল', 'size' => 'মাপ', 'brand' => 'ব্র্যান্ড', 'kg_metre' => 'এক মিটারে কত কেজি', 'kg_bag' => 'এক বস্তায় কত কেজি', 'feet_piece' => 'এক পিসে কত ফুট', 'sqft_piece' => 'এক পিসে কত বর্গফুট', 'pieces_box' => 'এক বক্সে কত পিস', 'pieces_bundle' => 'এক বান্ডিলে কত পিস', 'note' => 'নোট'],
            'options' => ['kind' => ['rod' => 'রড', 'cement' => 'সিমেন্ট', 'brick' => 'ইট', 'sand' => 'বালু', 'stone' => 'পাথর ও খোয়া', 'tile' => 'টাইলস', 'tin' => 'টিন', 'pipe' => 'পাইপ', 'wood' => 'কাঠ', 'paint' => 'রং', 'other' => 'অন্য']]],
        'en' => ['title' => 'Tons, bags, thousands and feet', 'singular' => 'Goods', 'fields' => ['kind' => 'What it is', 'size' => 'Size', 'brand' => 'Brand', 'kg_metre' => 'Kilos in one metre', 'kg_bag' => 'Kilos in one bag', 'feet_piece' => 'Feet in one piece', 'sqft_piece' => 'Square feet in one piece', 'pieces_box' => 'Pieces in one box', 'pieces_bundle' => 'Pieces in one bundle', 'note' => 'Note'],
            'options' => ['kind' => ['rod' => 'Rod', 'cement' => 'Cement', 'brick' => 'Bricks', 'sand' => 'Sand', 'stone' => 'Stone and chips', 'tile' => 'Tiles', 'tin' => 'Tin sheet', 'pipe' => 'Pipe', 'wood' => 'Wood', 'paint' => 'Paint', 'other' => 'Other']]],
    ],

    'examples' => [
        ['kind' => 'rod', 'size' => '12', 'brand' => 'নমুনা'],
        ['kind' => 'cement', 'kg_bag' => 50],
    ],
];
