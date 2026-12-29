<?php

// M70.01 What one product is made of: so much of one good. Generated with: php artisan hisab:crud factory_boms. Changed by hand after that
// (batch 41; keep when regenerating): item_id is one of the made goods or parts, the materials stand in factory_bom_lines, a change after
// use makes a new version (version, state used or old), Support\Boms is the only writer, a list is never deleted, only put away.

return [
    'model' => 'FactoryBom',
    'table' => 'factory_boms',
    'route' => 'factory_boms',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M70.01',
    'permission' => 'commerce.factory.bom',
    'menu' => false,
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'yield_qty' => ['type' => 'quantity', 'required' => true],
        'note' => ['type' => 'longtext', 'max' => 1000, 'searchable' => true, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'এক পণ্যে কী কী লাগে', 'singular' => 'উপকরণের তালিকা', 'fields' => ['yield_qty' => 'কত বানাতে', 'note' => 'বানানোর কথা']],
        'en' => ['title' => 'What a product needs', 'singular' => 'List of materials', 'fields' => ['yield_qty' => 'For how much', 'note' => 'Words on making it']],
    ],

    'examples' => [
        ['yield_qty' => 100, 'note' => 'নমুনা'],
        ['yield_qty' => 1],
    ],
];
