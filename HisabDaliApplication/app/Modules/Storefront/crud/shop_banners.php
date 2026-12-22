<?php

// M16.01 Banners of the shop's front page (/shop): the pictures at the top,
// each from a first day to a last day, in the order the admin gives. A click
// opens a category, a seller's product or a page of this website; an outside
// address cannot be given at all. The other blocks of the front page the
// admin will choose (M24.06) come with their own batch.
// Generated with: php artisan hisab:crud shop_banners. Hand-added after
// generating (keep when regenerating): the picture (private disk, drawn
// again), which field each kind of link needs, audit, "running now" on the
// list, and the two keys of this page (admin.shop_front.view and .update).

return [
    'model' => 'ShopBanner',
    'table' => 'shop_banners',
    'route' => 'shop_banners',
    'area' => 'admin',
    'module' => 'M16.01',
    'permission' => 'admin.shop_front',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'starts_on' => 'desc'],

    'fields' => [
        'title_bn' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true],
        'title_en' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true, 'list' => false],
        'text_bn' => ['type' => 'text', 'max' => 160, 'list' => false],
        'text_en' => ['type' => 'text', 'max' => 160, 'list' => false],
        'link_type' => ['type' => 'select', 'options' => ['none', 'category', 'product', 'page'], 'required' => true, 'default' => 'none', 'help' => true],
        'category_id' => ['type' => 'relation', 'model' => 'ProductCategory', 'table' => 'product_categories', 'help' => true, 'list' => false],
        'product_slug' => ['type' => 'text', 'max' => 100, 'help' => true, 'list' => false],
        'page' => ['type' => 'select', 'options' => ['products', 'sell', 'ads', 'services', 'track', 'pricing', 'help'], 'help' => true, 'list' => false],
        'starts_on' => ['type' => 'plan_date', 'required' => true],
        'ends_on' => ['type' => 'plan_date', 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'required' => true, 'default' => 10, 'help' => true],
        'is_active' => ['type' => 'boolean', 'default' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'দোকানের ব্যানার',
            'singular' => 'ব্যানার',
            'fields' => [
                'title_bn' => 'শিরোনাম (বাংলা)', 'title_en' => 'শিরোনাম (ইংরেজি)', 'text_bn' => 'ছোট লেখা (বাংলা)', 'text_en' => 'ছোট লেখা (ইংরেজি)',
                'link_type' => 'চাপলে কোথায় যাবে', 'category_id' => 'ক্যাটাগরি', 'product_slug' => 'পণ্যের ঠিকানা', 'page' => 'ওয়েবসাইটের পাতা',
                'starts_on' => 'কবে থেকে', 'ends_on' => 'কবে পর্যন্ত', 'sort' => 'ক্রম', 'is_active' => 'চালু',
            ],
            'options' => [
                'link_type' => ['none' => 'কোথাও না', 'category' => 'একটা ক্যাটাগরিতে', 'product' => 'একটা পণ্যে', 'page' => 'ওয়েবসাইটের একটা পাতায়'],
                'page' => ['products' => 'সব পণ্য', 'sell' => 'বিক্রি শুরু করুন', 'ads' => 'বিজ্ঞাপন', 'services' => 'সেবা', 'track' => 'অর্ডার কোথায় আছে', 'pricing' => 'দাম ও প্ল্যান', 'help' => 'সাহায্য'],
            ],
            'help' => [
                'link_type' => 'বাইরের কোনো ওয়েবসাইটের ঠিকানা দেওয়া যায় না।',
                'category_id' => 'শুধু "একটা ক্যাটাগরিতে" বাছলে লাগবে।',
                'product_slug' => 'শুধু "একটা পণ্যে" বাছলে লাগবে। পণ্যের পাতার পুরো ঠিকানা বা শেষ অংশ দিন।',
                'page' => 'শুধু "ওয়েবসাইটের একটা পাতায়" বাছলে লাগবে।',
                'ends_on' => 'এই দিনটাতেও দেখাবে। খালি রাখলে বন্ধ না করা পর্যন্ত চলবে।',
                'sort' => 'ছোট নম্বর আগে দেখায়।',
            ],
        ],
        'en' => [
            'title' => 'Shop banners',
            'singular' => 'Banner',
            'fields' => [
                'title_bn' => 'Title (Bangla)', 'title_en' => 'Title (English)', 'text_bn' => 'Short text (Bangla)', 'text_en' => 'Short text (English)',
                'link_type' => 'Where a click goes', 'category_id' => 'Category', 'product_slug' => 'Address of the product', 'page' => 'Page of the website',
                'starts_on' => 'From', 'ends_on' => 'Until', 'sort' => 'Order', 'is_active' => 'On',
            ],
            'options' => [
                'link_type' => ['none' => 'Nowhere', 'category' => 'To a category', 'product' => 'To a product', 'page' => 'To a page of the website'],
                'page' => ['products' => 'All products', 'sell' => 'Start selling', 'ads' => 'Ads', 'services' => 'Services', 'track' => 'Track an order', 'pricing' => 'Prices and plans', 'help' => 'Help'],
            ],
            'help' => [
                'link_type' => 'An address of another website cannot be given.',
                'category_id' => 'Needed only for "To a category".',
                'product_slug' => 'Needed only for "To a product". Give the full address of the product page or its last part.',
                'page' => 'Needed only for "To a page of the website".',
                'ends_on' => 'Shown on this day too. Leave empty to run until you switch it off.',
                'sort' => 'Smaller numbers come first.',
            ],
        ],
    ],

    // Two valid records for the generated test.
    'examples' => [
        ['title_bn' => 'নতুন ধানের চাল', 'title_en' => 'New season rice', 'text_bn' => 'সরাসরি কৃষকের কাছ থেকে', 'text_en' => 'Straight from the farm', 'link_type' => 'page', 'page' => 'products', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'sort' => 10, 'is_active' => true],
        ['title_bn' => 'শীতের কাপড়', 'title_en' => 'Winter clothes', 'text_bn' => 'সোয়েটার, শাল আর জ্যাকেট', 'text_en' => 'Sweaters, shawls and jackets', 'link_type' => 'none', 'starts_on' => '2026-12-15', 'ends_on' => '2027-01-31', 'sort' => 20, 'is_active' => false],
    ],
];
