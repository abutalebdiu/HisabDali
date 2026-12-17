<?php

// M12.06 Price list (দামের তালিকা) of one business: retail, wholesale,
// dealer or special prices, valid from / to a date, item rates per unit,
// customers assigned to a list (the list's customers are its "customer
// group"), and one default list per kind (pages /panel/price_lists).
// Business panel, sales area. Batch 9 (MS5, Release 2).
// Generated with: php artisan hisab:crud price_lists. Hand-added after
// generating (keep when regenerating): the lines (item, unit, rate in
// paisa) and the customers of a list on its page (PriceLists service), one
// default list per kind, valid_to not before valid_from, no delete of a
// list an outlet (M14.04) uses, the PriceBook lookup (contract 2) and its
// JSON route panel.price_lists.lookup.

return [
    'model' => 'PriceList',
    'table' => 'price_lists',
    'route' => 'price_lists',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M12.06',
    'permission' => 'core.sales.price_list',
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true],
        'kind' => ['type' => 'select', 'options' => ['retail', 'wholesale', 'dealer', 'special'], 'required' => true, 'default' => 'retail'],
        'valid_from' => ['type' => 'plan_date'],
        'valid_to' => ['type' => 'plan_date'],
        'is_default' => ['type' => 'boolean', 'default' => false],
        'active' => ['type' => 'boolean', 'default' => true],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'দামের তালিকা',
            'singular' => 'দামের তালিকা',
            'fields' => [
                'name' => 'তালিকার নাম',
                'kind' => 'কোন দাম',
                'valid_from' => 'কবে থেকে',
                'valid_to' => 'কবে পর্যন্ত',
                'is_default' => 'এই ধরনের মূল তালিকা',
                'active' => 'চালু',
                'notes' => 'নোট',
            ],
            'options' => [
                'kind' => ['retail' => 'খুচরা', 'wholesale' => 'পাইকারি', 'dealer' => 'ডিলার', 'special' => 'বিশেষ'],
            ],
            'help' => [
                'valid_from' => 'খালি রাখলে আজ থেকেই',
                'valid_to' => 'খালি রাখলে যতদিন বন্ধ না করেন',
                'is_default' => 'কাস্টমারের নিজের তালিকা না থাকলে এই ধরনের বিক্রিতে এই দাম বসবে',
            ],
        ],
        'en' => [
            'title' => 'Price lists',
            'singular' => 'Price list',
            'fields' => [
                'name' => 'List name',
                'kind' => 'Price kind',
                'valid_from' => 'Valid from',
                'valid_to' => 'Valid to',
                'is_default' => 'Main list of this kind',
                'active' => 'Active',
                'notes' => 'Notes',
            ],
            'options' => [
                'kind' => ['retail' => 'Retail', 'wholesale' => 'Wholesale', 'dealer' => 'Dealer', 'special' => 'Special'],
            ],
            'help' => [
                'valid_from' => 'Leave empty to start today',
                'valid_to' => 'Leave empty to keep it until you switch it off',
                'is_default' => 'Used for this kind of sale when the customer has no list of their own',
            ],
        ],
    ],
    'examples' => [
        ['name' => 'খুচরা দাম', 'kind' => 'retail', 'valid_from' => '2026-12-01', 'valid_to' => '', 'is_default' => '1', 'active' => '1', 'notes' => ''],
        ['name' => 'পাইকারি দাম ২০২৭', 'kind' => 'wholesale', 'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31', 'is_default' => '0', 'active' => '1', 'notes' => 'বড় দোকানদারদের জন্য'],
    ],

    'menu' => false, // PanelMenu links "দামের তালিকা" in the trade group (wiring A.md)
];
