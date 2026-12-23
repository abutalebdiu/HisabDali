<?php

// M80.12 Packages of ads for shops and dealers, by the month: how many ads
// beside the free ones, how often they go up by themselves, how many stand
// as TOP, the figures and the page of the shop, for every category and
// district or for one. Bought by a business (AdPackageOrders), never charged
// by itself.
// Generated with: php artisan hisab:crud ad_packages. Hand-added after
// generating (keep when regenerating): the tabs, the price kept in paisa,
// names of categories and districts, a package that was bought is switched
// off and not deleted, the last active one stays while packages are sold,
// only admin.settings.update may change them, audit.

return [
    'model' => 'AdPackage',
    'table' => 'ad_packages',
    'route' => 'ad_packages',
    'area' => 'admin',
    'module' => 'M80.12',
    'permission' => 'admin.ad_order',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'name_en' => 'asc'],

    'fields' => [
        'name_bn' => ['type' => 'text', 'min' => 2, 'max' => 60, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'min' => 2, 'max' => 60, 'required' => true, 'searchable' => true],
        'words_bn' => ['type' => 'longtext', 'max' => 300, 'required' => false, 'list' => false],
        'words_en' => ['type' => 'longtext', 'max' => 300, 'required' => false, 'list' => false],
        'price' => ['type' => 'money', 'required' => true, 'help' => true],
        'ads_more' => ['type' => 'integer', 'min' => 0, 'max' => 1000, 'required' => true, 'help' => true],
        'lift_hours' => ['type' => 'integer', 'min' => 3, 'max' => 168, 'required' => false, 'help' => true],
        'top_count' => ['type' => 'integer', 'min' => 0, 'max' => 50, 'required' => true, 'default' => 0, 'help' => true],
        'has_stats' => ['type' => 'boolean', 'default' => true, 'help' => true, 'list' => false],
        'has_shop_page' => ['type' => 'boolean', 'default' => true, 'help' => true, 'list' => false],
        'ad_category_id' => ['type' => 'relation', 'model' => 'AdCategory', 'table' => 'ad_categories', 'required' => false, 'help' => true],
        'district' => ['type' => 'code', 'max' => 30, 'required' => false, 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 999, 'default' => 0, 'help' => true, 'list' => false],
        'is_active' => ['type' => 'boolean', 'default' => true, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বিজ্ঞাপনের প্যাকেজ',
            'singular' => 'প্যাকেজ',
            'fields' => [
                'name_bn' => 'নাম (বাংলা)', 'name_en' => 'নাম (ইংরেজি)', 'words_bn' => 'দুই-এক কথায় (বাংলা)', 'words_en' => 'দুই-এক কথায় (ইংরেজি)', 'price' => 'এক মাসের দাম (টাকা)', 'ads_more' => 'বাড়তি বিজ্ঞাপন',
                'lift_hours' => 'কত ঘণ্টা পরপর নিজে উপরে ওঠে', 'top_count' => 'একসাথে কয়টা TOP', 'has_stats' => 'দোকানের সব বিজ্ঞাপনের হিসাবের পাতা', 'has_shop_page' => 'দোকানের নিজের পাতা', 'ad_category_id' => 'ক্যাটাগরি', 'district' => 'জেলা',
                'sort' => 'ক্রম', 'is_active' => 'চালু',
            ],
            'options' => [],
            'help' => [
                'price' => 'এক মাসের দাম। ৩, ৬ বা ১২ মাস কিনলে তত গুণ। বদলালে শুধু নতুন অর্ডারে লাগে।',
                'ads_more' => 'ফ্রি বিজ্ঞাপনের বাইরে দোকানের নামে আরও কয়টা। যত দিনে ফ্রি সীমা গোনা হয়, এটাও তত দিনে।',
                'lift_hours' => 'যেমন ২৪ বা ৪৮। খালি রাখলে নিজে থেকে ওঠে না। রাতে ওঠানো হয় না।',
                'top_count' => 'দোকান নিজে বেছে নেয় কোনগুলো। না থাকলে ০।',
                'has_stats' => 'কতবার দেখা হলো, নম্বর দেখা আর চ্যাট, দিন আর বিজ্ঞাপন অনুযায়ী।',
                'has_shop_page' => 'দোকানের সব বিজ্ঞাপন এক ঠিকানায়, দোকানের নিজের কথাসহ।',
                'ad_category_id' => 'খালি রাখলে সব ক্যাটাগরিতে খাটে। মূল ক্যাটাগরি বাছলে তার নিচের সবগুলোতেও।',
                'district' => 'খালি রাখলে সব জেলায় খাটে।',
                'sort' => 'ছোট সংখ্যা আগে দেখায়।',
                'is_active' => 'টিক তুলে দিলে আর কেনা যায় না। আগে কেনা মাসগুলো যেমন ছিল থাকবে।',
            ],
        ],
        'en' => [
            'title' => 'Packages of ads',
            'singular' => 'Package',
            'fields' => [
                'name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)', 'words_bn' => 'In a few words (Bangla)', 'words_en' => 'In a few words (English)', 'price' => 'Price for a month (Tk)', 'ads_more' => 'More ads',
                'lift_hours' => 'Goes up by itself every so many hours', 'top_count' => 'TOP ads at once', 'has_stats' => 'Page with the figures of all ads of the shop', 'has_shop_page' => 'A page of its own for the shop', 'ad_category_id' => 'Category', 'district' => 'District',
                'sort' => 'Order', 'is_active' => 'On',
            ],
            'options' => [],
            'help' => [
                'price' => 'For one month. 3, 6 or 12 months cost so many times as much. A change counts only for new orders.',
                'ads_more' => 'So many ads in the name of the shop beside the free ones, counted in the same number of days as the free ones.',
                'lift_hours' => 'For example 24 or 48. Empty: never by itself. Nothing is lifted at night.',
                'top_count' => 'The shop picks which ones. 0 when there are none.',
                'has_stats' => 'How often ads were seen, numbers shown and chats, by day and by ad.',
                'has_shop_page' => 'All ads of the shop at one address, with its own words.',
                'ad_category_id' => 'Empty: every category. A main category holds all those under it.',
                'district' => 'Empty: every district.',
                'sort' => 'Smaller numbers come first.',
                'is_active' => 'Off: it cannot be bought any more. Months that were bought stay as they are.',
            ],
        ],
    ],

    'examples' => [
        ['name_bn' => 'ছোট দোকান', 'name_en' => 'Small shop', 'price' => '500.00', 'ads_more' => 10, 'lift_hours' => 48, 'top_count' => 1, 'has_stats' => true, 'has_shop_page' => false, 'sort' => 1, 'is_active' => true],
        ['name_bn' => 'গাড়ির শোরুম', 'name_en' => 'Car dealer', 'price' => '2500.00', 'ads_more' => 40, 'lift_hours' => 24, 'top_count' => 3, 'has_stats' => true, 'has_shop_page' => true, 'sort' => 2, 'is_active' => true],
    ],
];
