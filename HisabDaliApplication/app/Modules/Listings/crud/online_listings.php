<?php

// M15.11 Online listings: what a buyer sees of a stock product (M09), kept
// apart from it: online name, long description, specifications, marketplace
// category, parcel weight and size, return rule and sale area (M15.13).
// Generated with: php artisan hisab:crud online_listings. Hand-added after
// generating (keep when regenerating): the products behind it with price,
// minimum order, wholesale steps and online quantity (M15.04, M15.05), up to
// 10 photos, states and review (M15.12), one click (M15.09), many at once and
// the file import (M15.10), the admin queue /admin/online_listings.

$scopes = ['pickup', 'district', 'division', 'country'];
$returns = ['none', 'on_delivery', 'days_3', 'days_7'];

return [
    'model' => 'OnlineListing',
    'table' => 'online_listings',
    'route' => 'online_listings',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M15.11',
    'permission' => 'commerce.seller.listing',
    'order_by' => ['updated_at' => 'desc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 140, 'required' => true, 'searchable' => true, 'help' => true],
        'name_en' => ['type' => 'text', 'max' => 140, 'searchable' => true, 'help' => true, 'list' => false],
        'category_id' => ['type' => 'relation', 'model' => 'ProductCategory', 'table' => 'product_categories', 'required' => true],
        'description' => ['type' => 'longtext', 'max' => 5000, 'help' => true, 'list' => false],
        'weight_kg' => ['type' => 'quantity', 'help' => true, 'list' => false],
        'length_cm' => ['type' => 'integer', 'min' => 1, 'max' => 1000, 'list' => false],
        'width_cm' => ['type' => 'integer', 'min' => 1, 'max' => 1000, 'list' => false],
        'height_cm' => ['type' => 'integer', 'min' => 1, 'max' => 1000, 'list' => false],
        'return_rule' => ['type' => 'select', 'options' => $returns, 'required' => true, 'default' => 'on_delivery', 'help' => true, 'list' => false],
        'return_note' => ['type' => 'text', 'max' => 300, 'list' => false],
        'sale_scope' => ['type' => 'select', 'options' => $scopes, 'required' => true, 'default' => 'country', 'help' => true],
        'status' => ['type' => 'select', 'options' => ['draft', 'in_review', 'live', 'paused', 'rejected'], 'required' => true, 'default' => 'draft', 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'অনলাইনের পণ্য',
            'singular' => 'অনলাইনের পণ্য',
            'fields' => [
                'name' => 'অনলাইনের নাম', 'name_en' => 'ইংরেজি নাম', 'category_id' => 'বাজারের ক্যাটাগরি', 'description' => 'বিস্তারিত বিবরণ',
                'weight_kg' => 'প্যাকেটের ওজন (কেজি)', 'length_cm' => 'লম্বা (সেমি)', 'width_cm' => 'চওড়া (সেমি)', 'height_cm' => 'উঁচু (সেমি)',
                'return_rule' => 'ফেরতের নিয়ম', 'return_note' => 'ফেরত নিয়ে বাড়তি কথা', 'sale_scope' => 'কোথায় বিক্রি করবেন', 'status' => 'অবস্থা',
            ],
            'options' => [
                'return_rule' => ['none' => 'ফেরত নেওয়া হয় না', 'on_delivery' => 'হাতে পাওয়ার সময় দেখে ফেরত', 'days_3' => '৩ দিনের মধ্যে ফেরত', 'days_7' => '৭ দিনের মধ্যে ফেরত'],
                'sale_scope' => ['pickup' => 'শুধু দোকান থেকে নেওয়া', 'district' => 'নিজ জেলা', 'division' => 'নিজ বিভাগ', 'country' => 'সারা দেশ'],
                'status' => ['draft' => 'খসড়া', 'in_review' => 'যাচাইয়ে', 'live' => 'চালু', 'paused' => 'বন্ধ', 'rejected' => 'বাতিল'],
            ],
            'help' => [
                'name' => 'ক্রেতা এই নাম দেখবেন আর খুঁজবেন।',
                'name_en' => 'ইংরেজিতে খুঁজলেও যেন পাওয়া যায়।',
                'description' => 'মান, কোথাকার, কীভাবে রাখতে হয়, প্যাকেটে কী আছে।',
                'weight_kg' => 'প্যাকেটসহ একটার ওজন। Delivery-র খরচ ধরতে লাগে।',
                'return_rule' => 'এই নিয়ম যা-ই হোক, ভুল বা নষ্ট পণ্য হিসাবডালির ঠিক করা দিন পর্যন্ত ফেরত নিতে হবে।',
                'sale_scope' => 'এর বাইরের ক্রেতা অর্ডার করতে পারবেন না।',
            ],
        ],
        'en' => [
            'title' => 'Online products',
            'singular' => 'Online product',
            'fields' => [
                'name' => 'Online name', 'name_en' => 'English name', 'category_id' => 'Market category', 'description' => 'Full description',
                'weight_kg' => 'Parcel weight (kg)', 'length_cm' => 'Length (cm)', 'width_cm' => 'Width (cm)', 'height_cm' => 'Height (cm)',
                'return_rule' => 'Return rule', 'return_note' => 'More about returns', 'sale_scope' => 'Where you sell it', 'status' => 'State',
            ],
            'options' => [
                'return_rule' => ['none' => 'No returns', 'on_delivery' => 'Check and return at the door', 'days_3' => 'Return within 3 days', 'days_7' => 'Return within 7 days'],
                'sale_scope' => ['pickup' => 'Pickup from the shop only', 'district' => 'Own district', 'division' => 'Own division', 'country' => 'Whole country'],
                'status' => ['draft' => 'Draft', 'in_review' => 'In review', 'live' => 'Live', 'paused' => 'Off', 'rejected' => 'Refused'],
            ],
            'help' => [
                'name' => 'Buyers see and search this name.',
                'name_en' => 'So it is found in English too.',
                'description' => 'Quality, origin, how to keep it, what is in the packet.',
                'weight_kg' => 'Weight of one with its packing. Used for the delivery charge.',
                'return_rule' => 'Whatever this rule says, a wrong or damaged product has to be taken back for as many days as HisabDali has set.',
                'sale_scope' => 'Buyers outside this area cannot order it.',
            ],
        ],
    ],

    'examples' => [
        ['name' => 'চিনিগুঁড়া চাল', 'name_en' => 'Chinigura rice', 'description' => 'পোলাও ও বিরিয়ানির সুগন্ধি চাল।', 'weight_kg' => '1.050', 'length_cm' => 20, 'width_cm' => 12, 'height_cm' => 6, 'return_rule' => 'on_delivery', 'sale_scope' => 'country'],
        ['name' => 'দেশি পেঁয়াজ', 'name_en' => 'Local onion', 'description' => 'ফরিদপুরের দেশি পেঁয়াজ।', 'weight_kg' => '1.000', 'length_cm' => 25, 'width_cm' => 15, 'height_cm' => 10, 'return_rule' => 'days_3', 'sale_scope' => 'district'],
    ],

    'menu' => false, // PanelMenu links it only when M15 is on
];
