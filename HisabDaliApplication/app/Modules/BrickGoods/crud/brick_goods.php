<?php

// M72.04 Classes of ready bricks. Generated with: php artisan hisab:crud brick_goods. Changed by hand after that (batch 43; keep when
// regenerating): one row beside one item of M09 (item_id unique); the item is made with it, kept in pieces and sold by the thousand;
// Support\Classes is the only writer. Sorting into classes, the stock and selling are pages of a process, written by hand.

return [
    'model' => 'BrickGood',
    'table' => 'brick_goods',
    'route' => 'brick_goods',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M72.04',
    'permission' => 'commerce.brick.stock',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'grade' => ['type' => 'select', 'options' => ['one', 'two', 'picket', 'broken', 'other'], 'required' => true, 'default' => 'one'],
        'word' => ['type' => 'text', 'max' => 40, 'searchable' => true],
        'rate' => ['type' => 'money'],
        'sort' => ['type' => 'integer', 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'ইটের শ্রেণি ও স্টক', 'singular' => 'ইটের শ্রেণি', 'fields' => ['grade' => 'কোন শ্রেণি', 'word' => 'নিজের নাম', 'rate' => 'হাজারে দর', 'sort' => 'তালিকায় কত নম্বরে'],
            'options' => ['grade' => ['one' => '১ নম্বর', 'two' => '২ নম্বর', 'picket' => 'পিকেট', 'broken' => 'আধলা ও টুকরা', 'other' => 'অন্য']]],
        'en' => ['title' => 'Classes of bricks and stock', 'singular' => 'Class of bricks', 'fields' => ['grade' => 'Class', 'word' => 'Your own name', 'rate' => 'Rate for a thousand', 'sort' => 'Place in the list'],
            'options' => ['grade' => ['one' => 'Number 1', 'two' => 'Number 2', 'picket' => 'Picket', 'broken' => 'Halves and pieces', 'other' => 'Other']]],
    ],

    'examples' => [
        ['grade' => 'one'],
        ['grade' => 'picket'],
    ],
];
