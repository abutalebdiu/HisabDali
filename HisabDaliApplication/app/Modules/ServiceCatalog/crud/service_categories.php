<?php

// M81.01 Kinds of service (AC, plumbing, cleaning ...). The slug is the key of
// the one category list of shop, ads and services
// (App\Support\Site\MarketCategories), so it never changes.
// Generated with: php artisan hisab:crud service_categories. Hand-added after
// generating (keep when regenerating): the tabs of the pages of services, the
// keys admin.service.view/update, amounts kept in paisa (min_paisa, max_paisa,
// visit_max_paisa), commission in hundredths of a percent (commission_bp) and the
// police rule as yes, no or null (police_required, batch 23), one in use is
// switched off and not deleted, audit.

return [
    'model' => 'ServiceCategory',
    'table' => 'service_categories',
    'route' => 'service_categories',
    'area' => 'admin',
    'module' => 'M81.01',
    'permission' => 'admin.service',
    'menu' => false,
    'order_by' => ['position' => 'asc', 'name_en' => 'asc'],

    'fields' => [
        'slug' => ['type' => 'code', 'max' => 40, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true, 'list' => false],
        'name_bn' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'icon' => ['type' => 'text', 'max' => 8, 'help' => true, 'list' => false],
        'warranty_days' => ['type' => 'integer', 'min' => 0, 'max' => 365, 'help' => true],
        'min_price' => ['type' => 'money', 'help' => true, 'list' => false],
        'max_price' => ['type' => 'money', 'help' => true, 'list' => false],
        'visit_max' => ['type' => 'money_or_zero', 'help' => true, 'list' => false],
        'commission_percent' => ['type' => 'percent', 'help' => true, 'list' => false],
        'police_rule' => ['type' => 'select', 'options' => ['optional', 'required'], 'help' => true, 'list' => false],
        'goods_list' => ['type' => 'boolean', 'default' => false, 'help' => true, 'list' => false],
        'position' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'required' => true, 'default' => 100],
        'is_active' => ['type' => 'boolean', 'default' => true, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'সেবার ধরন',
            'singular' => 'ধরন',
            'fields' => ['slug' => 'কোড', 'name_bn' => 'নাম (বাংলা)', 'name_en' => 'নাম (ইংরেজি)', 'icon' => 'ছোট ছবি (ইমোজি)', 'warranty_days' => 'ওয়ারেন্টি (দিন)', 'min_price' => 'সবচেয়ে কম দাম (টাকা)', 'max_price' => 'সবচেয়ে বেশি দাম (টাকা)', 'visit_max' => 'ভিজিট চার্জ সর্বোচ্চ (টাকা)', 'commission_percent' => 'HisabDali-র কমিশন (%)', 'police_rule' => 'পুলিশ ক্লিয়ারেন্স', 'goods_list' => 'জিনিসের তালিকা লাগবে', 'position' => 'ক্রম', 'is_active' => 'চালু'],
            'help' => [
                'slug' => 'ছোট হাতের ইংরেজি অক্ষর, সংখ্যা আর - (যেমন ac বা mobile-computer)। ওয়েবসাইটের ঠিকানায় থাকে, পরে বদলানো যাবে না।',
                'icon' => 'একটা ইমোজি দিন, যেমন ❄️।',
                'warranty_days' => 'কাজের ওয়ারেন্টি। খালি রাখলে সেটিংয়ের দিন চলে, ০ লিখলে ওয়ারেন্টি নেই। কোনো সেবার নিজের দিন থাকলে সেটাই চলে।',
                'min_price' => 'সেবাদাতা এর কমে দাম দিতে পারবেন না। সেটিংয়ে দামের সীমা চালু থাকলেই খাটে।',
                'max_price' => 'সেবাদাতা এর বেশি দাম দিতে পারবেন না। সেটিংয়ে দামের সীমা চালু থাকলেই খাটে।',
                'visit_max' => 'খালি রাখলে সেটিংয়ের অঙ্ক চলে। ভিজিট চার্জের সীমা চালু থাকলেই খাটে।',
                'commission_percent' => 'খালি রাখলে সেটিংয়ের হার চলে, ০ লিখলে এই ধরনে কমিশন নেই। সর্বোচ্চ ৫০। সেটিংয়ে কমিশন চালু থাকলেই খাটে, আর শুধু নতুন বুকিংয়ে।',
                'police_rule' => 'না বাছলে সেটিংয়ের নিয়ম চলে।',
                'goods_list' => 'টিক দিলে এই ধরনের কাজে দুজন মিলে জিনিসের তালিকায় রাজি না হলে কাজ শুরু করা যায় না। বাসা বদলের মতো কাজে দিন।',
                'is_active' => 'টিক তুলে দিলে এই ধরন আর এর সব সেবা ওয়েবসাইটে দেখা যাবে না, নতুন বুকিংও হবে না।',
            ],
            'options' => ['police_rule' => ['optional' => 'ঐচ্ছিক', 'required' => 'বাধ্যতামূলক']],
        ],
        'en' => [
            'title' => 'Kinds of service',
            'singular' => 'Kind',
            'fields' => ['slug' => 'Code', 'name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)', 'icon' => 'Small picture (emoji)', 'warranty_days' => 'Warranty (days)', 'min_price' => 'Lowest price (Tk)', 'max_price' => 'Highest price (Tk)', 'visit_max' => 'Highest visit charge (Tk)', 'commission_percent' => 'Commission of HisabDali (%)', 'police_rule' => 'Police clearance', 'goods_list' => 'A list of goods is needed', 'position' => 'Order', 'is_active' => 'On'],
            'help' => [
                'slug' => 'Lower-case English letters, digits and - (for example ac or mobile-computer). It stands in the address of the page and cannot be changed later.',
                'icon' => 'One emoji, for example ❄️.',
                'warranty_days' => 'Warranty on the work. Empty: the days of the settings. 0: no warranty. A service with days of its own goes by those.',
                'min_price' => 'A provider cannot ask less. Counts only while price limits are on in the settings.',
                'max_price' => 'A provider cannot ask more. Counts only while price limits are on in the settings.',
                'visit_max' => 'Empty: the amount of the settings. Counts only while the limit of the visit charge is on.',
                'commission_percent' => 'Empty: the percent of the settings. 0: no commission for this kind. At most 50. Counts only while commission is on in the settings, and for new bookings only.',
                'police_rule' => 'Not chosen: the rule of the settings.',
                'goods_list' => 'With a tick, work of this kind cannot begin until both sides have agreed on a list of the goods. For work like a house move.',
                'is_active' => 'Off: this kind and all its services are not shown on the website and cannot be booked.',
            ],
            'options' => ['police_rule' => ['optional' => 'Optional', 'required' => 'Required']],
        ],
    ],

    'examples' => [
        ['slug' => 'garden-work', 'name_bn' => 'বাগানের কাজ', 'name_en' => 'Garden work', 'icon' => '🌳', 'warranty_days' => 3, 'min_price' => '200.00', 'max_price' => '5000.00', 'visit_max' => '300.00', 'commission_percent' => '12.50', 'police_rule' => 'required', 'goods_list' => true, 'position' => 210, 'is_active' => true],
        ['slug' => 'music-lessons', 'name_bn' => 'গান শেখানো', 'name_en' => 'Music lessons', 'icon' => '🎸', 'warranty_days' => 0, 'min_price' => '150.00', 'max_price' => '2500.00', 'visit_max' => '100.00', 'commission_percent' => '0', 'police_rule' => 'optional', 'goods_list' => false, 'position' => 220, 'is_active' => true],
    ],
];
