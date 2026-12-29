<?php

// M67.01 Goods of a bakery: which items (M09) are made, which are raw materials and what is packed in. Generated with: php artisan
// hisab:crud bake_goods. Changed by hand after that (batch 40; keep when regenerating): the item is item_id (unique), new ones are made
// by Items\Support\ItemBook in the same form or all at once, Support\BakeBook is the only writer, the list shows what is in the store,
// and taking one off the list leaves the item as it is.

return [
    'model' => 'BakeGood',
    'table' => 'bake_goods',
    'route' => 'bake_goods',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M67.01',
    'permission' => 'core.inventory.item',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['made', 'raw', 'pack'], 'required' => true, 'default' => 'made'],
        'shelf_days' => ['type' => 'integer', 'min' => 0, 'max' => 1000],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'list' => false],
        // Only so that the list can be searched; the name is the item's, there is no such column.
        'name' => ['type' => 'text', 'max' => 120, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'যা বানাই ও যা লাগে', 'singular' => 'মাল', 'fields' => ['kind' => 'এটা কী', 'shelf_days' => 'কত দিন ভালো থাকে', 'sort' => 'তালিকায় কত নম্বরে', 'name' => 'নাম'],
            'options' => ['kind' => ['made' => 'আমরা বানাই', 'raw' => 'কাঁচামাল', 'pack' => 'প্যাকেট বা বাক্স']]],
        'en' => ['title' => 'What we make and use', 'singular' => 'Good', 'fields' => ['kind' => 'What it is', 'shelf_days' => 'Days it keeps', 'sort' => 'Place on the list', 'name' => 'Name'],
            'options' => ['kind' => ['made' => 'We make it', 'raw' => 'Raw material', 'pack' => 'Packet or box']]],
    ],

    'examples' => [
        ['kind' => 'made', 'sort' => 1, 'name' => 'নমুনা মিষ্টি'],
        ['kind' => 'raw', 'sort' => 2, 'name' => 'নমুনা ময়দা'],
    ],
];
