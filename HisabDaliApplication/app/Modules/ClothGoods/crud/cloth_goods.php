<?php

// M62.01 Clothes of a shop: one good (পাঞ্জাবি) of which each size, colour and design is an ordinary item of M09.
// Generated with: php artisan hisab:crud cloth_goods. Changed by hand after that (batch 37; keep when regenerating): the sizes stand in
// cloth_variants (item_id unique), made in the same form out of a grid by Items\Support\ItemBook, Support\ClothBook is the only writer,
// the page of a good is a grid of size by colour with what the store holds, and there is no delete: a size is taken out of use.

return [
    'model' => 'ClothGood',
    'table' => 'cloth_goods',
    'route' => 'cloth_goods',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M62.01',
    'permission' => 'core.inventory.item',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'kind' => ['type' => 'text', 'max' => 40],
        'brand' => ['type' => 'text', 'max' => 60, 'searchable' => true],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'কাপড়, সাইজ ও রং', 'singular' => 'কাপড়', 'fields' => ['name' => 'নাম', 'kind' => 'কী ধরনের', 'brand' => 'ব্র্যান্ড', 'note' => 'নোট']],
        'en' => ['title' => 'Clothes, sizes and colours', 'singular' => 'Clothes', 'fields' => ['name' => 'Name', 'kind' => 'What kind', 'brand' => 'Brand', 'note' => 'Note']],
    ],

    'examples' => [
        ['name' => 'নমুনা পাঞ্জাবি', 'kind' => 'পাঞ্জাবি', 'brand' => 'নমুনা'],
        ['name' => 'নমুনা থ্রি-পিস', 'kind' => 'থ্রি-পিস'],
    ],
];
