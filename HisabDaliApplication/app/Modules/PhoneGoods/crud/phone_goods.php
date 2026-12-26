<?php

// M63.01, M63.02 Goods of a phone and electronics shop: what a shop has to know of an item (M09) beside the item itself: which number a
// piece has (IMEI, serial, none) and which warranty goes with it. Generated with: php artisan hisab:crud phone_goods. Changed by hand after
// that (batch 38; keep when regenerating): the item is item_id (unique), made in the same form by Items\Support\ItemBook, Support\PhoneBook is
// the only writer, service_center_id, the list with what stands in the shop, and pages are addressed by the item (/panel/phone_goods/{good}).

return [
    'model' => 'PhoneGood',
    'table' => 'phone_goods',
    'route' => 'phone_goods',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M63.01',
    'permission' => 'core.inventory.item',
    'menu' => false,
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['phone', 'tablet', 'laptop', 'tv_fridge', 'accessory', 'part', 'other'], 'required' => true, 'default' => 'phone'],
        'brand' => ['type' => 'text', 'max' => 60, 'searchable' => true],
        'model' => ['type' => 'text', 'max' => 100, 'searchable' => true],
        'number_kind' => ['type' => 'select', 'options' => ['imei', 'serial', 'none'], 'required' => true, 'default' => 'none'],
        'two_numbers' => ['type' => 'boolean', 'default' => false],
        'warranty_by' => ['type' => 'select', 'options' => ['company', 'shop', 'none'], 'required' => true, 'default' => 'none'],
        'warranty_months' => ['type' => 'integer', 'min' => 0, 'max' => 240, 'list' => false],
        'replace_days' => ['type' => 'integer', 'min' => 0, 'max' => 365, 'list' => false],
        'warranty_words' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'মোবাইল ও ইলেকট্রনিক্স পণ্য', 'singular' => 'পণ্য', 'fields' => ['kind' => 'কী জিনিস', 'brand' => 'ব্র্যান্ড', 'model' => 'মডেল', 'number_kind' => 'প্রতি পিসের নম্বর', 'two_numbers' => 'দুই সিম (দুটো IMEI)', 'warranty_by' => 'ওয়ারেন্টি কে দেয়', 'warranty_months' => 'কত মাস', 'replace_days' => 'কত দিনের মধ্যে বদলে দেয়', 'warranty_words' => 'ওয়ারেন্টিতে যা পড়ে না'],
            'options' => ['kind' => ['phone' => 'মোবাইল ফোন', 'tablet' => 'ট্যাব', 'laptop' => 'ল্যাপটপ', 'tv_fridge' => 'টিভি, ফ্রিজ, এসি', 'accessory' => 'চার্জার, কভার, হেডফোন', 'part' => 'পার্টস', 'other' => 'অন্য'], 'number_kind' => ['imei' => 'IMEI', 'serial' => 'সিরিয়াল', 'none' => 'নম্বর লাগে না'], 'warranty_by' => ['company' => 'কোম্পানি', 'shop' => 'দোকান', 'none' => 'ওয়ারেন্টি নেই']]],
        'en' => ['title' => 'Mobile and electronics goods', 'singular' => 'Good', 'fields' => ['kind' => 'What it is', 'brand' => 'Brand', 'model' => 'Model', 'number_kind' => 'Number of each piece', 'two_numbers' => 'Two SIMs (two IMEIs)', 'warranty_by' => 'Who gives the warranty', 'warranty_months' => 'How many months', 'replace_days' => 'Replaced within how many days', 'warranty_words' => 'What the warranty does not cover'],
            'options' => ['kind' => ['phone' => 'Mobile phone', 'tablet' => 'Tablet', 'laptop' => 'Laptop', 'tv_fridge' => 'TV, fridge, AC', 'accessory' => 'Charger, cover, headphones', 'part' => 'Parts', 'other' => 'Other'], 'number_kind' => ['imei' => 'IMEI', 'serial' => 'Serial', 'none' => 'No number'], 'warranty_by' => ['company' => 'The company', 'shop' => 'The shop', 'none' => 'No warranty']]],
    ],

    'examples' => [
        ['kind' => 'phone', 'brand' => 'নমুনা', 'model' => 'A1', 'number_kind' => 'imei', 'warranty_by' => 'company', 'warranty_months' => 12],
        ['kind' => 'accessory', 'brand' => 'নমুনা', 'model' => 'C2', 'number_kind' => 'none', 'warranty_by' => 'shop', 'replace_days' => 7],
    ],
];
