<?php

// M60.01 Feed, vet medicine and other goods of a feed shop: what a shop has to know of an item (M09) beside the item itself.
// Generated with: php artisan hisab:crud feed_goods. Changed by hand after that (batch 36; keep when regenerating): the item is
// item_id (unique), made in the same form by Items\Support\ItemBook, Support\Goods is the only writer, the list is by kind and
// company with what the store holds, and pages are addressed by the item (/panel/feed_goods/{item}).

return [
    'model' => 'FeedGood',
    'table' => 'feed_goods',
    'route' => 'feed_goods',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M60.01',
    'permission' => 'core.inventory.item',
    'menu' => false,
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['feed', 'medicine', 'vaccine', 'supplement', 'tool'], 'required' => true, 'default' => 'feed'],
        'company_name' => ['type' => 'text', 'max' => 100, 'searchable' => true],
        'keep_cool' => ['type' => 'boolean', 'default' => false],
        'after_days' => ['type' => 'text', 'max' => 200, 'list' => false],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'ফিড ও ওষুধ', 'singular' => 'পণ্য', 'fields' => ['kind' => 'কী জিনিস', 'company_name' => 'কোম্পানি', 'keep_cool' => 'ঠান্ডায় রাখতে হয়', 'after_days' => 'কত দিন পর মাংস, দুধ বা ডিম বেচা যাবে', 'note' => 'নোট'],
            'options' => ['kind' => ['feed' => 'ফিড', 'medicine' => 'ওষুধ', 'vaccine' => 'টিকা', 'supplement' => 'ভিটামিন ও মিনারেল', 'tool' => 'সরঞ্জাম']]],
        'en' => ['title' => 'Feed and medicine', 'singular' => 'Goods', 'fields' => ['kind' => 'What it is', 'company_name' => 'Company', 'keep_cool' => 'Keep it cool', 'after_days' => 'After how many days meat, milk or eggs may be sold', 'note' => 'Note'],
            'options' => ['kind' => ['feed' => 'Feed', 'medicine' => 'Medicine', 'vaccine' => 'Vaccine', 'supplement' => 'Vitamins and minerals', 'tool' => 'Tools']]],
    ],

    'examples' => [
        ['kind' => 'feed', 'company_name' => 'নমুনা ফিড কোম্পানি', 'keep_cool' => false],
        ['kind' => 'vaccine', 'company_name' => 'নমুনা ভেট কোম্পানি', 'keep_cool' => true],
    ],
];
