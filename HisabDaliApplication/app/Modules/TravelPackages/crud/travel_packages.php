<?php

// M44.01 Packages of a travel agency (travel_packages): hajj, umrah, a tour. Pages /panel/travel_packages. Business
// panel, module M44. Batch 27. Generated with: php artisan hisab:crud travel_packages. Hand-added after generating
// (keep when regenerating): the page of a package with its groups (days, seats, prices, steps), the paper to give out
// and its text to copy, the settings with the licences, the list of a group, delete only while a package has no group,
// permission service.travel.package.manage on every write, the module:M44 gate, one form view, the model in
// TravelPackages\Models.

return [
    'model' => 'TravelPackage',
    'table' => 'travel_packages',
    'route' => 'travel_packages',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M44.01',
    'permission' => 'service.travel.package',
    'order_by' => ['sort' => 'asc', 'name' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['hajj', 'umrah', 'tour', 'other'], 'required' => true, 'default' => 'umrah'],
        'name' => ['type' => 'text', 'min' => 2, 'max' => 120, 'required' => true, 'searchable' => true, 'help' => true],
        'days' => ['type' => 'integer', 'min' => 1, 'max' => 365, 'required' => true],
        'nights' => ['type' => 'integer', 'min' => 0, 'max' => 365, 'list' => false],
        'places' => ['type' => 'text', 'max' => 200, 'searchable' => true, 'help' => true],
        'includes' => ['type' => 'longtext', 'max' => 2000, 'list' => false, 'help' => true],
        'excludes' => ['type' => 'longtext', 'max' => 2000, 'list' => false, 'help' => true],
        'description' => ['type' => 'longtext', 'max' => 2000, 'list' => false],
        'terms' => ['type' => 'longtext', 'max' => 4000, 'list' => false, 'help' => true],
        'needs_passport' => ['type' => 'boolean', 'default' => true, 'list' => false],
        'needs_visa' => ['type' => 'boolean', 'default' => true, 'list' => false],
        'needs_vaccine' => ['type' => 'boolean', 'default' => false, 'list' => false],
        'active' => ['type' => 'boolean', 'default' => true, 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'list' => false, 'default' => 0],
    ],

    'labels' => [
        'bn' => [
            'title' => 'প্যাকেজ', 'singular' => 'প্যাকেজ',
            'fields' => ['kind' => 'ধরন', 'name' => 'প্যাকেজের নাম', 'days' => 'কত দিন', 'nights' => 'কত রাত', 'places' => 'কোথায় কোথায়', 'includes' => 'প্যাকেজে যা আছে', 'excludes' => 'প্যাকেজে যা নেই', 'description' => 'বর্ণনা', 'terms' => 'শর্ত', 'needs_passport' => 'পাসপোর্ট লাগে', 'needs_visa' => 'ভিসা লাগে', 'needs_vaccine' => 'টিকার সনদ লাগে', 'active' => 'এখন দেওয়া হয়', 'sort' => 'তালিকায় ক্রম'],
            'options' => ['kind' => ['hajj' => 'হজ', 'umrah' => 'ওমরাহ', 'tour' => 'ট্যুর', 'other' => 'অন্যান্য']],
            'help' => ['name' => 'যেমন: ওমরাহ ১৪ দিন', 'places' => 'যেমন: মক্কা, মদিনা', 'includes' => 'এক লাইনে একটা, যেমন: যাওয়া-আসার টিকিট', 'excludes' => 'এক লাইনে একটা, যেমন: ব্যক্তিগত খরচ', 'terms' => 'আপনার এজেন্সির নিজের কথা। ছাপানো কাগজে আসে।', 'active' => 'টিক তুলে দিলে নতুন গ্রুপ করা যাবে না। আগের গ্রুপ থাকবে।'],
        ],
        'en' => [
            'title' => 'Packages', 'singular' => 'Package',
            'fields' => ['kind' => 'Kind', 'name' => 'Name of the package', 'days' => 'Days', 'nights' => 'Nights', 'places' => 'Places', 'includes' => 'What is in it', 'excludes' => 'What is not in it', 'description' => 'Description', 'terms' => 'Terms', 'needs_passport' => 'Needs a passport', 'needs_visa' => 'Needs a visa', 'needs_vaccine' => 'Needs a vaccine certificate', 'active' => 'Offered now', 'sort' => 'Place in the list'],
            'options' => ['kind' => ['hajj' => 'Hajj', 'umrah' => 'Umrah', 'tour' => 'Tour', 'other' => 'Other']],
            'help' => ['name' => 'For example: Umrah, 14 days', 'places' => 'For example: Makkah, Madinah', 'includes' => 'One thing on a line, for example: return tickets', 'excludes' => 'One thing on a line, for example: personal expenses', 'terms' => 'In your agency\'s own words. Printed on the paper you give out.', 'active' => 'Without the tick no new group can be made. Earlier groups stay.'],
        ],
    ],
    'examples' => [
        ['kind' => 'umrah', 'name' => 'নমুনা: ওমরাহ ১৪ দিন', 'days' => '14', 'nights' => '13', 'places' => 'মক্কা, মদিনা', 'needs_vaccine' => '1', 'active' => '1'],
        ['kind' => 'tour', 'name' => 'নমুনা: কক্সবাজার ৩ দিন', 'days' => '3', 'nights' => '2', 'places' => 'কক্সবাজার', 'active' => '1'],
    ],

    'menu' => false, // the menu of a travel agency has it (PanelMenu)
];
