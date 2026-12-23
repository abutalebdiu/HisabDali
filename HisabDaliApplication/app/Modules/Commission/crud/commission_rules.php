<?php

// M18.02 Commission rules: the percent HisabDali takes of goods sold online,
// for every seller, a product category (its sub-categories too) or one
// seller, each with the days it counts for. The most exact rule wins: the
// seller's own, then the category's, then its parent's, then everybody's.
// Generated with: php artisan hisab:crud commission_rules. Hand-added after
// generating (keep when regenerating): the seller typed as a number
// (SE-26-00001), which field each scope needs, one rule at a time for the same
// place, audit, the two keys of this page (admin.commission.view, .update).
// An order keeps the percent of the day it was placed, so a changed or
// deleted rule never touches an order already placed.

return [
    'model' => 'CommissionRule',
    'table' => 'commission_rules',
    'route' => 'commission_rules',
    'area' => 'admin',
    'module' => 'M18.02',
    'permission' => 'admin.commission',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'scope' => ['type' => 'select', 'options' => ['all', 'category', 'seller'], 'required' => true, 'default' => 'all'],
        'category_id' => ['type' => 'relation', 'model' => 'ProductCategory', 'table' => 'product_categories', 'help' => true],
        'business_id' => ['type' => 'relation', 'model' => 'Business', 'table' => 'businesses', 'help' => true],
        'percent' => ['type' => 'percent', 'required' => true, 'help' => true],
        'starts_on' => ['type' => 'plan_date', 'required' => true],
        'ends_on' => ['type' => 'plan_date', 'help' => true],
        'note' => ['type' => 'text', 'max' => 200, 'required' => true, 'searchable' => true, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'Commission-এর নিয়ম',
            'singular' => 'Commission-এর নিয়ম',
            'fields' => ['scope' => 'কার জন্য', 'category_id' => 'ক্যাটাগরি', 'business_id' => 'বিক্রেতার নম্বর', 'percent' => 'শতাংশ (%)', 'starts_on' => 'কবে থেকে', 'ends_on' => 'কবে পর্যন্ত', 'note' => 'কেন'],
            'options' => ['scope' => ['all' => 'সবার জন্য', 'category' => 'একটা ক্যাটাগরি', 'seller' => 'একজন বিক্রেতা']],
            'help' => [
                'category_id' => 'শুধু "একটা ক্যাটাগরি" বাছলে লাগবে। এর ভিতরের ক্যাটাগরিতেও চলবে।', 'business_id' => 'শুধু "একজন বিক্রেতা" বাছলে লাগবে। যেমন SE-26-00001',
                'percent' => 'পণ্যের দামের উপর। Delivery চার্জ আর বাড়তি VAT-এর উপর ধরা হয় না। ০ দিলে commission নেই।', 'ends_on' => 'এই দিনটাতেও চলবে। খালি রাখলে চলতে থাকবে।',
            ],
        ],
        'en' => [
            'title' => 'Commission rules',
            'singular' => 'Commission rule',
            'fields' => ['scope' => 'For', 'category_id' => 'Category', 'business_id' => 'Seller number', 'percent' => 'Percent (%)', 'starts_on' => 'From', 'ends_on' => 'Until', 'note' => 'Reason'],
            'options' => ['scope' => ['all' => 'Everybody', 'category' => 'One category', 'seller' => 'One seller']],
            'help' => [
                'category_id' => 'Only when you choose "One category". Counts for the categories inside it too.', 'business_id' => 'Only when you choose "One seller", for example SE-26-00001',
                'percent' => 'Of the price of the goods, never of the delivery charge or of VAT on top. 0 = no commission.', 'ends_on' => 'Counts on this day too. Leave empty to keep it running.',
            ],
        ],
    ],

    'examples' => [
        ['scope' => 'all', 'percent' => '2', 'starts_on' => '2027-01-01', 'note' => 'শুরুর হার'],
    ],
];
