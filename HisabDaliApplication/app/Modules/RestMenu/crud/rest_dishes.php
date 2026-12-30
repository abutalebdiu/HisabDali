<?php

// M82.01 Dishes of a restaurant. Generated with: php artisan hisab:crud rest_dishes. Changed by hand after that (batch 46; keep when
// regenerating): sections stand in rest_sections and sizes in rest_dish_sizes, every size is an item of M09 made by
// Items\Support\ItemBook with its price on the item, Support\MenuBook is the only writer, the list is the menu by section, and the
// route is rest_menu.

return [
    'model' => 'RestDish',
    'table' => 'rest_dishes',
    'route' => 'rest_dishes',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M82.01',
    'permission' => 'service.restaurant.menu',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 100, 'list' => false],
        'kind' => ['type' => 'select', 'options' => ['cooked', 'bought'], 'required' => true, 'default' => 'cooked'],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'list' => false],
        'note' => ['type' => 'text', 'max' => 160, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'মেনু', 'singular' => 'খাবার', 'fields' => ['name' => 'খাবারের নাম', 'name_en' => 'ইংরেজি নাম (চাইলে)', 'kind' => 'এটা কী', 'sort' => 'তালিকায় কত নম্বরে', 'note' => 'মেনুতে একটা কথা (চাইলে)'],
            'options' => ['kind' => ['cooked' => 'আমরা রান্না করি', 'bought' => 'কিনে এনে বিক্রি করি']]],
        'en' => ['title' => 'Menu', 'singular' => 'Dish', 'fields' => ['name' => 'Name of the dish', 'name_en' => 'English name (optional)', 'kind' => 'What it is', 'sort' => 'Place on the list', 'note' => 'A line on the menu (optional)'],
            'options' => ['kind' => ['cooked' => 'We cook it', 'bought' => 'We buy and sell it']]],
    ],

    'examples' => [
        ['name' => 'নমুনা ভাত', 'kind' => 'cooked', 'sort' => 1],
        ['name' => 'নমুনা পানি', 'kind' => 'bought', 'sort' => 2],
    ],
];
