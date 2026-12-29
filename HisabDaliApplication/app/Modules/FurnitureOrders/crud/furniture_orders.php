<?php

// M71.01 Quotes and orders for furniture. Generated with: php artisan hisab:crud furniture_orders. Changed by hand after that (batch 42;
// keep when regenerating): only the list and the plain fields started here. An order is a process: written by Support\FurnitureOrders with an
// operation (furniture_order), its pieces and prices; bill and money by Support\FurnitureMoney.

return [
    'model' => 'FurnitureOrder',
    'table' => 'furniture_orders',
    'route' => 'furniture_orders',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M71.01',
    'permission' => 'commerce.furniture.order',
    'menu' => false,
    'order_by' => ['ready_on' => 'asc'],

    'fields' => [
        'ready_on' => ['type' => 'date'],
        'valid_until' => ['type' => 'date'],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'ফার্নিচারের অর্ডার', 'singular' => 'অর্ডার', 'fields' => ['ready_on' => 'কবে দেওয়ার কথা', 'valid_until' => 'দাম কত দিন পর্যন্ত থাকবে', 'note' => 'অন্য কথা']],
        'en' => ['title' => 'Orders for furniture', 'singular' => 'Order', 'fields' => ['ready_on' => 'Promised for', 'valid_until' => 'Price holds until', 'note' => 'Other words']],
    ],

    'examples' => [
        ['ready_on' => '2027-01-30', 'note' => 'নমুনা: বক্স খাট, সেগুন কাঠ'],
        ['valid_until' => '2027-01-25'],
    ],
];
