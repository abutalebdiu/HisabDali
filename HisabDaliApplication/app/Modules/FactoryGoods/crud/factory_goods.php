<?php

// M70 Goods of a small factory: which items (M09) are made, made to be used here, raw materials and packing. Generated with: php artisan
// hisab:crud factory_goods. Changed by hand after that (batch 41; keep when regenerating): the item is item_id (unique), new ones are made
// by Items\Support\ItemBook in the same form, Support\FactoryBook is the only writer, two lists (made and raw) show what is in the store,
// and taking one off the list leaves the item as it is.

return [
    'model' => 'FactoryGood',
    'table' => 'factory_goods',
    'route' => 'factory_goods',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M70',
    'permission' => 'core.inventory.item',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['made', 'part', 'raw', 'pack'], 'required' => true, 'default' => 'made'],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'list' => false],
        // Only so that the list can be searched; the name is the item's, there is no such column.
        'name' => ['type' => 'text', 'max' => 120, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'তৈরি পণ্য', 'singular' => 'পণ্য', 'fields' => ['kind' => 'এটা কী', 'sort' => 'তালিকায় কত নম্বরে', 'name' => 'নাম'],
            'options' => ['kind' => ['made' => 'তৈরি পণ্য', 'part' => 'যন্ত্রাংশ বা অংশ', 'raw' => 'কাঁচামাল', 'pack' => 'প্যাকেট বা কার্টন']]],
        'en' => ['title' => 'Finished goods', 'singular' => 'Good', 'fields' => ['kind' => 'What it is', 'sort' => 'Place on the list', 'name' => 'Name'],
            'options' => ['kind' => ['made' => 'Finished good', 'part' => 'Part', 'raw' => 'Raw material', 'pack' => 'Packet or carton']]],
    ],

    'examples' => [
        ['kind' => 'made', 'sort' => 1, 'name' => 'নমুনা বালতি'],
        ['kind' => 'raw', 'sort' => 2, 'name' => 'নমুনা প্লাস্টিক দানা'],
    ],
];
