<?php

// M15.08 An online order as its seller sees it. Generated with:
// php artisan hisab:crud seller_orders. An order is made only by
// SellerOrders::place() (M17 calls it), so the add, edit and delete pages were
// taken out after generating; the lines, the steps, the actions (accept, pack,
// hand over, picked up, refuse, cancel), the packing slip and the buyer's
// status page are written by hand (keep when regenerating).

return [
    'model' => 'SellerOrder',
    'table' => 'seller_orders',
    'route' => 'seller_orders',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M15.08',
    'permission' => 'commerce.seller.order',
    'order_by' => ['placed_at' => 'desc'],

    'fields' => [
        'number' => ['type' => 'text', 'max' => 20, 'required' => true, 'unique' => true, 'searchable' => true],
        'state' => ['type' => 'select', 'options' => ['unpaid', 'new', 'accepted', 'packed', 'handed_over', 'delivered', 'picked_up', 'came_back', 'refused', 'cancelled'], 'required' => true, 'default' => 'new', 'form' => false],
        'method' => ['type' => 'select', 'options' => ['delivery', 'pickup'], 'required' => true, 'default' => 'delivery'],
        'buyer_name' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true],
        'buyer_mobile' => ['type' => 'mobile', 'required' => true, 'searchable' => true],
        'buyer_address' => ['type' => 'text', 'max' => 300, 'list' => false],
        'buyer_note' => ['type' => 'text', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'অনলাইন অর্ডার',
            'singular' => 'অর্ডার',
            'fields' => ['number' => 'অর্ডার নম্বর', 'state' => 'অবস্থা', 'method' => 'কীভাবে নেবেন', 'buyer_name' => 'ক্রেতার নাম', 'buyer_mobile' => 'মোবাইল', 'buyer_address' => 'ঠিকানা', 'buyer_note' => 'ক্রেতার কথা'],
            'options' => [
                'state' => ['unpaid' => 'টাকার অপেক্ষা', 'new' => 'নতুন', 'accepted' => 'নেওয়া হয়েছে', 'packed' => 'প্যাক করা', 'handed_over' => 'পাঠানো হয়েছে', 'delivered' => 'ক্রেতা পেয়েছেন', 'came_back' => 'ফেরত এসেছে', 'picked_up' => 'ক্রেতা নিয়ে গেছেন', 'refused' => 'নেওয়া হয়নি', 'cancelled' => 'বাতিল'],
                'method' => ['delivery' => 'Delivery', 'pickup' => 'দোকান থেকে নেবেন'],
            ],
        ],
        'en' => [
            'title' => 'Online orders',
            'singular' => 'Order',
            'fields' => ['number' => 'Order number', 'state' => 'State', 'method' => 'How they get it', 'buyer_name' => 'Buyer', 'buyer_mobile' => 'Mobile', 'buyer_address' => 'Address', 'buyer_note' => 'Note from the buyer'],
            'options' => [
                'state' => ['unpaid' => 'Waiting for payment', 'new' => 'New', 'accepted' => 'Accepted', 'packed' => 'Packed', 'handed_over' => 'Sent', 'delivered' => 'Delivered', 'came_back' => 'Came back', 'picked_up' => 'Picked up', 'refused' => 'Refused', 'cancelled' => 'Cancelled'],
                'method' => ['delivery' => 'Delivery', 'pickup' => 'Pickup from the shop'],
            ],
        ],
    ],

    'examples' => [
        ['number' => 'SO-26-000001', 'method' => 'delivery', 'buyer_name' => 'করিম মিয়া', 'buyer_mobile' => '01712345678', 'buyer_address' => 'বাসা ৫, কলেজ রোড'],
        ['number' => 'SO-26-000002', 'method' => 'pickup', 'buyer_name' => 'সালমা বেগম', 'buyer_mobile' => '01812345678'],
    ],

    'menu' => false, // PanelMenu links it only when M15 is on
];
