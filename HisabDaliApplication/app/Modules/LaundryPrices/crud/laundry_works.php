<?php

// M43.02 Kinds of work of a laundry. Definition for: php artisan hisab:crud laundry_works. Changed by hand after that:
// written by Support\Catalog together with the item (type service) behind each, by the piece or by the kilo is fixed
// once it is written, out of use instead of delete, one form view, the sample list.

return [
    'model' => 'LaundryWork',
    'table' => 'laundry_works',
    'route' => 'laundry_works',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M43.02',
    'permission' => 'service.laundry.price',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'name_bn' => 'asc'],

    'fields' => [
        'item_id' => ['type' => 'relation', 'model' => 'Item', 'table' => 'items', 'required' => true, 'form' => false, 'list' => false],
        'name_bn' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 100, 'searchable' => true],
        'unit' => ['type' => 'select', 'options' => ['piece', 'kg'], 'required' => true, 'default' => 'piece', 'help' => true],
        'days' => ['type' => 'integer', 'min' => 0, 'max' => 60, 'required' => true, 'default' => 2, 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'required' => true, 'default' => 0, 'list' => false, 'help' => true],
        'active' => ['type' => 'boolean', 'default' => true, 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কাজের ধরন',
            'singular' => 'কাজের ধরন',
            'fields' => ['item_id' => 'পণ্যের তালিকার সেবা', 'name_bn' => 'কাজের নাম', 'name_en' => 'নাম (ইংরেজি)', 'unit' => 'দাম কীভাবে', 'days' => 'সাধারণত কয় দিন লাগে', 'sort' => 'তালিকায় ক্রম', 'active' => 'চালু'],
            'options' => ['unit' => ['piece' => 'কাপড় প্রতি', 'kg' => 'কেজি প্রতি']],
            'help' => ['unit' => 'একবার লেখা হলে এটা আর বদলানো যায় না।', 'days' => 'অর্ডার লেখার সময় কবে দেবেন, তা এখান থেকে ধরা হয়। সেখানে বদলানো যায়।', 'sort' => 'ছোট সংখ্যা আগে আসে।'],
        ],
        'en' => [
            'title' => 'Kinds of work',
            'singular' => 'Kind of work',
            'fields' => ['item_id' => 'Service in the list of products', 'name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)', 'unit' => 'Price by', 'days' => 'Days it usually takes', 'sort' => 'Order in the list', 'active' => 'In use'],
            'options' => ['unit' => ['piece' => 'The piece', 'kg' => 'The kilo']],
            'help' => ['unit' => 'This cannot be changed once it is written.', 'days' => 'The day an order is ready is proposed from it. It can be changed in the order.', 'sort' => 'Smaller numbers come first.'],
        ],
    ],

    'examples' => [
        ['name_bn' => 'ধোয়া ও ইস্ত্রি', 'name_en' => 'Wash and iron', 'unit' => 'piece', 'days' => 2, 'sort' => 1],
        ['name_bn' => 'কেজি হিসাবে ধোয়া', 'name_en' => 'Wash by the kilo', 'unit' => 'kg', 'days' => 2, 'sort' => 2],
    ],
];
