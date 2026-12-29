<?php

// M70.02 Production orders. Generated with: php artisan hisab:crud factory_orders. Changed by hand after that (batch 41; keep when
// regenerating): only the list and the plain fields started here. An order is a process: written by Support\Orders with an operation
// (factory_order) and a copy of the list of materials; what was made is written by Support\FactoryRuns with a voucher.

return [
    'model' => 'FactoryOrder',
    'table' => 'factory_orders',
    'route' => 'factory_orders',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M70.02',
    'permission' => 'commerce.factory.order',
    'menu' => false,
    'order_by' => ['start_on' => 'desc'],

    'fields' => [
        'qty' => ['type' => 'quantity', 'required' => true],
        'start_on' => ['type' => 'date', 'required' => true],
        'ready_on' => ['type' => 'date'],
        'for_whom' => ['type' => 'text', 'max' => 120, 'searchable' => true],
        'note' => ['type' => 'longtext', 'max' => 1000, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'উৎপাদন অর্ডার', 'singular' => 'উৎপাদন অর্ডার', 'fields' => ['qty' => 'কত বানাতে হবে', 'start_on' => 'কবে শুরু', 'ready_on' => 'কবের মধ্যে চাই', 'for_whom' => 'কার জন্য', 'note' => 'মাপ, নকশা বা অন্য কথা']],
        'en' => ['title' => 'Production orders', 'singular' => 'Production order', 'fields' => ['qty' => 'How much to make', 'start_on' => 'Start on', 'ready_on' => 'Needed by', 'for_whom' => 'For whom', 'note' => 'Size, drawing or other words']],
    ],

    'examples' => [
        ['qty' => 200, 'start_on' => '2027-01-14', 'ready_on' => '2027-01-20', 'for_whom' => 'নমুনা দোকান'],
        ['qty' => 50, 'start_on' => '2027-01-16'],
    ],
];
