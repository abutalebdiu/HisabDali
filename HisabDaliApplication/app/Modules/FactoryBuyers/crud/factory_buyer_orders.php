<?php

// M70.05 Orders of buyers of a small factory. Generated with: php artisan hisab:crud factory_buyer_orders. Changed by hand after that (batch 42; keep when
// regenerating): the row hangs on an ordinary sales order (quotation_id, unique) that holds buyer, goods, prices, advances and bills; Support\BuyerOrders is the
// only writer; the place is encrypted; the state is read from the papers; the routes are /panel/factory_buyers; adding, delivering and calling off are a process.

return [
    'model' => 'FactoryBuyerOrder',
    'table' => 'factory_buyer_orders',
    'route' => 'factory_buyer_orders',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M70.05',
    'permission' => 'commerce.factory.buyer',
    'menu' => false,
    'order_by' => ['needed_on' => 'asc'],

    'fields' => [
        'buyer_number' => ['type' => 'text', 'max' => 60, 'searchable' => true],
        'needed_on' => ['type' => 'date', 'required' => true],
        'place' => ['type' => 'text', 'max' => 200, 'list' => false],
        'packing' => ['type' => 'text', 'max' => 200, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'ক্রেতার অর্ডার', 'singular' => 'অর্ডার', 'fields' => ['buyer_number' => 'ক্রেতার অর্ডার নম্বর', 'needed_on' => 'কবে দিতে হবে', 'place' => 'কোথায় পৌঁছাবেন', 'packing' => 'প্যাকেট কেমন হবে']],
        'en' => ['title' => 'Orders of buyers', 'singular' => 'Order', 'fields' => ['buyer_number' => 'Order number of the buyer', 'needed_on' => 'Deliver by', 'place' => 'Where to deliver', 'packing' => 'How to pack']],
    ],

    'examples' => [['buyer_number' => 'PO-12', 'needed_on' => '2027-01-20', 'packing' => '২৫টা করে কার্টনে'], ['needed_on' => '2027-01-25']],
];
