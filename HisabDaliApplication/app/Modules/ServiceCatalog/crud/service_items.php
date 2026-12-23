<?php

// M81.01 Services people can book: what is in it, what is not, how long it
// takes, days of warranty and how the price is made. The price itself is the
// provider's (App\Modules\ServiceProviders).
// Generated with: php artisan hisab:crud service_items. Hand-added after
// generating (keep when regenerating): the tabs of the pages of services, the
// keys admin.service.view/update, the filter by kind, the options of a service
// on its own page (ServiceOptionController), how the price is made stays once
// a provider has set prices, one in use is switched off and not deleted, audit.

return [
    'model' => 'ServiceItem',
    'table' => 'service_items',
    'route' => 'service_items',
    'area' => 'admin',
    'module' => 'M81.01',
    'permission' => 'admin.service',
    'menu' => false,
    'order_by' => ['position' => 'asc', 'name_en' => 'asc'],

    'fields' => [
        'service_category_id' => ['type' => 'relation', 'model' => 'ServiceCategory', 'table' => 'service_categories', 'required' => true],
        'slug' => ['type' => 'code', 'max' => 60, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true, 'list' => false],
        'name_bn' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true],
        'icon' => ['type' => 'text', 'max' => 8, 'help' => true, 'list' => false],
        'price_type' => ['type' => 'select', 'options' => ['fixed', 'visit_quote', 'hourly'], 'required' => true, 'default' => 'fixed', 'help' => true],
        'minutes' => ['type' => 'integer', 'min' => 5, 'max' => 10080, 'required' => true, 'default' => 60, 'help' => true],
        'warranty_days' => ['type' => 'integer', 'min' => 0, 'max' => 365, 'help' => true, 'list' => false],
        'includes_bn' => ['type' => 'longtext', 'max' => 2000, 'help' => true, 'list' => false],
        'includes_en' => ['type' => 'longtext', 'max' => 2000, 'list' => false],
        'excludes_bn' => ['type' => 'longtext', 'max' => 2000, 'help' => true, 'list' => false],
        'excludes_en' => ['type' => 'longtext', 'max' => 2000, 'list' => false],
        'about_bn' => ['type' => 'longtext', 'max' => 2000, 'help' => true, 'list' => false],
        'about_en' => ['type' => 'longtext', 'max' => 2000, 'list' => false],
        'position' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'required' => true, 'default' => 100, 'list' => false],
        'is_active' => ['type' => 'boolean', 'default' => true, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'সেবার তালিকা',
            'singular' => 'সেবা',
            'fields' => ['service_category_id' => 'ধরন', 'slug' => 'কোড', 'name_bn' => 'নাম (বাংলা)', 'name_en' => 'নাম (ইংরেজি)', 'icon' => 'ছোট ছবি (ইমোজি)', 'price_type' => 'দাম কীভাবে', 'minutes' => 'কত মিনিট লাগে', 'warranty_days' => 'ওয়ারেন্টি (দিন)', 'includes_bn' => 'কী কী থাকছে (বাংলা)', 'includes_en' => 'কী কী থাকছে (ইংরেজি)', 'excludes_bn' => 'কী কী থাকছে না (বাংলা)', 'excludes_en' => 'কী কী থাকছে না (ইংরেজি)', 'about_bn' => 'দুই-এক কথা (বাংলা)', 'about_en' => 'দুই-এক কথা (ইংরেজি)', 'position' => 'ক্রম', 'is_active' => 'চালু'],
            'options' => ['price_type' => ['fixed' => 'ঠিক করা দাম', 'visit_quote' => 'এসে দেখে দাম', 'hourly' => 'ঘণ্টা হিসাবে']],
            'help' => [
                'slug' => 'ছোট হাতের ইংরেজি অক্ষর, সংখ্যা আর - (যেমন ac-jet-wash)। ওয়েবসাইটের ঠিকানায় থাকে, পরে বদলানো যাবে না।',
                'icon' => 'একটা ইমোজি দিন। খালি রাখলে ধরনের ছবিটাই দেখাবে।',
                'price_type' => 'ঠিক করা দামে প্রতিটা অপশনের আলাদা দাম থাকে। এসে দেখে দাম হলে আগে শুধু ভিজিট চার্জ। সেবাদাতারা দাম বসানোর পরে এটা আর বদলানো যায় না।',
                'minutes' => 'সাধারণত যত মিনিট লাগে।',
                'warranty_days' => 'খালি রাখলে ধরনের দিন চলে। ০ লিখলে ওয়ারেন্টি নেই।',
                'includes_bn' => 'এক লাইনে একটা করে লিখুন।',
                'excludes_bn' => 'এক লাইনে একটা করে লিখুন, যেমন যন্ত্রাংশের দাম।',
                'about_bn' => 'সেবার পাতায় নামের নিচে দেখায়।',
                'is_active' => 'টিক তুলে দিলে ওয়েবসাইটে দেখা যাবে না, নতুন বুকিংও হবে না। আগের বুকিং যেমন ছিল থাকবে।',
            ],
        ],
        'en' => [
            'title' => 'Services',
            'singular' => 'Service',
            'fields' => ['service_category_id' => 'Kind', 'slug' => 'Code', 'name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)', 'icon' => 'Small picture (emoji)', 'price_type' => 'How it is priced', 'minutes' => 'Minutes it takes', 'warranty_days' => 'Warranty (days)', 'includes_bn' => 'What is included (Bangla)', 'includes_en' => 'What is included (English)', 'excludes_bn' => 'What is not included (Bangla)', 'excludes_en' => 'What is not included (English)', 'about_bn' => 'A word about it (Bangla)', 'about_en' => 'A word about it (English)', 'position' => 'Order', 'is_active' => 'On'],
            'options' => ['price_type' => ['fixed' => 'Fixed price', 'visit_quote' => 'Price after a look', 'hourly' => 'By the hour']],
            'help' => [
                'slug' => 'Lower-case English letters, digits and - (for example ac-jet-wash). It stands in the address of the page and cannot be changed later.',
                'icon' => 'One emoji. Empty: the picture of its kind.',
                'price_type' => 'Fixed: every option has a price. After a look: only the visit charge is known before. It cannot be changed once providers have set prices.',
                'minutes' => 'About how long the work takes.',
                'warranty_days' => 'Empty: the days of its kind. 0: no warranty.',
                'includes_bn' => 'One thing on each line.',
                'excludes_bn' => 'One thing on each line, for example the price of parts.',
                'about_bn' => 'Shown under the name on the page of the service.',
                'is_active' => 'Off: not shown on the website and cannot be booked. Earlier bookings stay as they are.',
            ],
        ],
    ],

    'examples' => [
        ['slug' => 'lawn-mowing', 'name_bn' => 'ঘাস কাটা', 'name_en' => 'Lawn mowing', 'icon' => '🌱', 'price_type' => 'fixed', 'minutes' => 90, 'warranty_days' => 0, 'includes_bn' => 'ঘাস কাটা', 'includes_en' => 'Mowing', 'excludes_bn' => 'সার', 'excludes_en' => 'Fertiliser', 'about_bn' => 'ছোট উঠানের জন্য', 'about_en' => 'For small yards', 'position' => 10, 'is_active' => true],
        ['slug' => 'tree-care', 'name_bn' => 'গাছের যত্ন', 'name_en' => 'Tree care', 'icon' => '🌳', 'price_type' => 'visit_quote', 'minutes' => 120, 'warranty_days' => 5, 'includes_bn' => 'ডাল ছাঁটা', 'includes_en' => 'Pruning', 'excludes_bn' => 'ডাল সরানো', 'excludes_en' => 'Taking branches away', 'about_bn' => 'ফলের গাছ', 'about_en' => 'Fruit trees', 'position' => 20, 'is_active' => true],
    ],
];
