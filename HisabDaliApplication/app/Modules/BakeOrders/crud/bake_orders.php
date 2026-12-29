<?php

// M67.03 Orders for events at a bakery or sweet shop. Generated with: php artisan hisab:crud bake_orders. Changed by hand after that (batch 40; keep when
// regenerating): the row hangs on an ordinary sales order (quotation_id, unique) that holds customer, goods, prices, advances and bills; Support\BakeOrders is
// the only writer; place and words on the cake are encrypted; the state is read from the papers; adding, handing over and calling off are a process.

return [
    'model' => 'BakeOrder',
    'table' => 'bake_orders',
    'route' => 'bake_orders',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M67.03',
    'permission' => 'commerce.bakery.order',
    'menu' => false,
    'order_by' => ['needed_on' => 'asc'],

    'fields' => [
        'occasion' => ['type' => 'select', 'options' => ['wedding', 'holud', 'birthday', 'milad', 'office', 'other'], 'required' => true, 'default' => 'wedding', 'filter' => true],
        'needed_on' => ['type' => 'date', 'required' => true],
        'needed_at' => ['type' => 'text', 'max' => 5],
        'given_how' => ['type' => 'select', 'options' => ['fetch', 'take'], 'required' => true, 'default' => 'fetch'],
        'place' => ['type' => 'text', 'max' => 200, 'list' => false],
        'cake_words' => ['type' => 'text', 'max' => 100, 'list' => false],
        'packing' => ['type' => 'text', 'max' => 200, 'list' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'অনুষ্ঠানের অর্ডার', 'singular' => 'অর্ডার', 'fields' => ['occasion' => 'কী অনুষ্ঠান', 'needed_on' => 'কবে লাগবে', 'needed_at' => 'কয়টায়', 'given_how' => 'কীভাবে নেবেন', 'place' => 'কোথায় পৌঁছাবেন', 'cake_words' => 'কেকে কী লেখা থাকবে', 'packing' => 'প্যাকেট কেমন হবে'],
            'options' => ['occasion' => ['wedding' => 'বিয়ে', 'holud' => 'গায়ে হলুদ', 'birthday' => 'জন্মদিন', 'milad' => 'মিলাদ', 'office' => 'অফিস', 'other' => 'অন্য'], 'given_how' => ['fetch' => 'দোকান থেকে নেবেন', 'take' => 'পৌঁছে দেব']]],
        'en' => ['title' => 'Orders for events', 'singular' => 'Order', 'fields' => ['occasion' => 'Occasion', 'needed_on' => 'Needed on', 'needed_at' => 'At what time', 'given_how' => 'How it is handed over', 'place' => 'Where to take it', 'cake_words' => 'Words on the cake', 'packing' => 'How to pack'],
            'options' => ['occasion' => ['wedding' => 'Wedding', 'holud' => 'Gaye holud', 'birthday' => 'Birthday', 'milad' => 'Milad', 'office' => 'Office', 'other' => 'Other'], 'given_how' => ['fetch' => 'Fetched from the shop', 'take' => 'Taken to the customer']]],
    ],

    'examples' => [['occasion' => 'wedding', 'needed_on' => '2027-01-15', 'needed_at' => '10:00', 'given_how' => 'fetch'], ['occasion' => 'birthday', 'needed_on' => '2027-01-16', 'given_how' => 'take']],
];
