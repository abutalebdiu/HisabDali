<?php

// M15.06 A seller's delivery area, own charges, time to get ready and pickup.
// Generated with: php artisan hisab:crud seller_delivery_rules. One row per
// business, so after generating it was cut to one form (/panel/seller/delivery,
// routes panel.seller_delivery.edit and .update). Hand-added (keep when
// regenerating): the districts not served, the pickup days, and that an own
// charge is never above the HisabDali rate.

return [
    'model' => 'SellerDeliveryRule',
    'table' => 'seller_delivery_rules',
    'route' => 'seller_delivery_rules',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M15.06',
    'permission' => 'commerce.seller.delivery',

    'fields' => [
        'sends' => ['type' => 'boolean', 'default' => true, 'help' => true],
        'widest_scope' => ['type' => 'select', 'options' => ['district', 'division', 'country'], 'required' => true, 'default' => 'country', 'help' => true],
        'charge_upazila' => ['type' => 'integer', 'min' => 0, 'max' => 100000, 'list' => false],
        'charge_district' => ['type' => 'integer', 'min' => 0, 'max' => 100000, 'list' => false],
        'charge_division' => ['type' => 'integer', 'min' => 0, 'max' => 100000, 'list' => false],
        'charge_country' => ['type' => 'integer', 'min' => 0, 'max' => 100000, 'list' => false],
        'free_from' => ['type' => 'integer', 'min' => 1, 'max' => 10000000, 'help' => true, 'list' => false],
        'ready_hours' => ['type' => 'integer', 'min' => 1, 'max' => 336, 'required' => true, 'default' => 24, 'help' => true],
        'pickup' => ['type' => 'boolean', 'default' => false, 'help' => true],
        'pickup_place' => ['type' => 'text', 'max' => 200, 'searchable' => true, 'help' => true, 'list' => false],
        'pickup_note' => ['type' => 'text', 'max' => 300, 'help' => true, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'Delivery ও pickup',
            'singular' => 'Delivery-র নিয়ম',
            'fields' => [
                'sends' => 'আমি পণ্য পাঠাই', 'widest_scope' => 'সবচেয়ে দূরে কোথায় পাঠান',
                'charge_upazila' => 'একই উপজেলায় (টাকা)', 'charge_district' => 'নিজ জেলায় (টাকা)', 'charge_division' => 'নিজ বিভাগে (টাকা)', 'charge_country' => 'সারা দেশে (টাকা)',
                'free_from' => 'কত টাকার অর্ডারে delivery ফ্রি', 'ready_hours' => 'তৈরি করতে কত ঘণ্টা লাগে',
                'pickup' => 'ক্রেতা নিজে এসে নিতে পারেন', 'pickup_place' => 'কোথা থেকে নেবেন', 'pickup_note' => 'ক্রেতার জন্য কথা',
            ],
            'options' => ['widest_scope' => ['district' => 'শুধু নিজ জেলায়', 'division' => 'নিজ বিভাগে', 'country' => 'সারা দেশে']],
            'help' => [
                'sends' => 'বন্ধ রাখলে ক্রেতা শুধু এসে নিতে পারবেন।',
                'widest_scope' => 'কোনো পণ্যের নিজের বিক্রির এলাকা আরও ছোট হলে সেটাই চলবে।',
                'free_from' => 'খালি রাখলে শুধু HisabDali-র ফ্রি delivery-র নিয়ম চলবে।',
                'ready_hours' => 'অর্ডার নেওয়ার পর পণ্য প্যাক করে হাতে দিতে যত সময় লাগে।',
                'pickup' => 'দোকান থেকে নিলে delivery-র খরচ নেই।',
                'pickup_place' => 'দোকানের ঠিকানা, পাশে কী আছে।',
                'pickup_note' => 'যেমন: আসার আগে ফোন করবেন।',
            ],
        ],
        'en' => [
            'title' => 'Delivery and pickup',
            'singular' => 'Delivery rules',
            'fields' => [
                'sends' => 'I send goods', 'widest_scope' => 'The farthest you send to',
                'charge_upazila' => 'Same upazila (taka)', 'charge_district' => 'Own district (taka)', 'charge_division' => 'Own division (taka)', 'charge_country' => 'Whole country (taka)',
                'free_from' => 'Free delivery from an order of (taka)', 'ready_hours' => 'Hours you need to get it ready',
                'pickup' => 'Buyers may come and take it', 'pickup_place' => 'Where they take it from', 'pickup_note' => 'A word for the buyer',
            ],
            'options' => ['widest_scope' => ['district' => 'Own district only', 'division' => 'Own division', 'country' => 'Whole country']],
            'help' => [
                'sends' => 'When off, buyers can only come and take the goods.',
                'widest_scope' => 'A product with a smaller sale area of its own keeps that one.',
                'free_from' => 'Leave empty to use only the free delivery rule of HisabDali.',
                'ready_hours' => 'From taking the order until the packed goods are handed over.',
                'pickup' => 'No delivery charge when they take it from the shop.',
                'pickup_place' => 'The address of the shop and what is near it.',
                'pickup_note' => 'For example: call before you come.',
            ],
        ],
    ],

    'examples' => [
        ['sends' => true, 'widest_scope' => 'country', 'charge_district' => 40, 'ready_hours' => 24, 'pickup' => true, 'pickup_place' => 'কলেজ রোড, সাভার'],
        ['sends' => true, 'widest_scope' => 'district', 'charge_district' => 30, 'ready_hours' => 6, 'pickup' => false],
    ],

    'menu' => false, // PanelMenu links it only when M15 is on
];
