<?php

// M68.02 Menus and decorations with a price by guest or fixed. Definition for: php artisan hisab:crud event_packages.
// Changed by hand after that (batch 40; keep when regenerating): written by Support\Packages, with rows of what is in it (event_package_items),
// a copy at one press, a sheet to print, and a used package is only not offered any more.

return [
    'model' => 'EventPackage',
    'table' => 'event_packages',
    'route' => 'event_packages',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M68.02',
    'permission' => 'service.events.package',
    'menu' => false,
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['menu', 'decor', 'other'], 'required' => true, 'default' => 'menu', 'filter' => true],
        'name' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true],
        'price_by' => ['type' => 'select', 'options' => ['per_guest', 'fixed'], 'required' => true, 'default' => 'per_guest'],
        'price' => ['type' => 'money', 'required' => true],
        'least_guests' => ['type' => 'integer', 'min' => 1, 'max' => 100000, 'help' => true],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
        'is_active' => ['type' => 'boolean', 'default' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'মেনু ও সাজসজ্জার প্যাকেজ', 'singular' => 'প্যাকেজ',
            'fields' => ['kind' => 'কিসের প্যাকেজ', 'name' => 'নাম', 'price_by' => 'দাম কীভাবে', 'price' => 'দাম', 'least_guests' => 'কমপক্ষে কত অতিথির দাম', 'note' => 'নোট', 'is_active' => 'এখন দেওয়া হয়'],
            'options' => ['kind' => ['menu' => 'খাবারের মেনু', 'decor' => 'সাজসজ্জা', 'other' => 'অন্য'], 'price_by' => ['per_guest' => 'প্রতি অতিথি', 'fixed' => 'এক দামে']],
            'help' => ['least_guests' => 'অতিথি এর কম হলেও এত জনের দাম ধরা হবে। না থাকলে খালি রাখুন।']],
        'en' => ['title' => 'Menus and decorations', 'singular' => 'Package',
            'fields' => ['kind' => 'What for', 'name' => 'Name', 'price_by' => 'How it is priced', 'price' => 'Price', 'least_guests' => 'Least guests charged', 'note' => 'Note', 'is_active' => 'Offered now'],
            'options' => ['kind' => ['menu' => 'Menu', 'decor' => 'Decoration', 'other' => 'Other'], 'price_by' => ['per_guest' => 'For each guest', 'fixed' => 'One price']],
            'help' => ['least_guests' => 'With fewer guests this many are still charged. Leave it empty if there is none.']],
    ],

    'examples' => [
        ['kind' => 'menu', 'name' => 'কাচ্চি মেনু', 'price_by' => 'per_guest', 'price' => '450.00', 'least_guests' => 100, 'is_active' => true],
        ['kind' => 'decor', 'name' => 'গায়ে হলুদের স্টেজ', 'price_by' => 'fixed', 'price' => '15000.00', 'is_active' => true],
    ],
];
