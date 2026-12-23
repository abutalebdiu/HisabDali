<?php

// M42.03 What a salon offers to be paid ahead (salon_plans): packages ("10
// facials for ৳8,000, 6 months") and membership cards (fee, months, percent
// off). Pages /panel/salon_plans. Business panel, module M42. Batch 26.
// Generated with: php artisan hisab:crud salon_plans. Hand-added after
// generating (keep when regenerating): the services of a package and how many
// times each, money in paisa and percent in hundredths, archive instead of
// delete once something was sold, permission service.salon.package.manage on
// every write, the module:M42 gate, the model in SalonPackages\Models.

return [
    'model' => 'SalonPlan',
    'table' => 'salon_plans',
    'route' => 'salon_plans',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M42.03',
    'permission' => 'service.salon.package',
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['package', 'card'], 'required' => true, 'default' => 'package'],
        'name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 80, 'list' => false],
        'price' => ['type' => 'money', 'required' => true],
        'months' => ['type' => 'integer', 'min' => 1, 'max' => 60],
        'services_percent' => ['type' => 'percent', 'list' => false],
        'goods_percent' => ['type' => 'percent', 'list' => false],
        'back_percent' => ['type' => 'integer', 'min' => 0, 'max' => 100, 'list' => false],
        'note' => ['type' => 'text', 'max' => 200, 'list' => false],
        'status' => ['type' => 'select', 'options' => ['active', 'archived'], 'required' => true, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'প্যাকেজ ও কার্ডের তালিকা',
            'singular' => 'প্যাকেজ বা কার্ড',
            'fields' => [
                'kind' => 'কী ধরনের', 'name' => 'নাম', 'name_en' => 'নাম (ইংরেজি)', 'price' => 'দাম', 'months' => 'কত মাস চলবে',
                'services_percent' => 'সেবায় ছাড় (%)', 'goods_percent' => 'পণ্যে ছাড় (%)', 'back_percent' => 'ফেরত নিলে কত ভাগ দেবেন (%)', 'note' => 'নোট', 'status' => 'অবস্থা',
            ],
            'options' => ['kind' => ['package' => 'প্যাকেজ', 'card' => 'মেম্বারশিপ কার্ড'], 'status' => ['active' => 'চালু', 'archived' => 'বন্ধ']],
            'help' => [
                'name' => 'যেমন: ১০টা ফেসিয়াল',
                'months' => 'কেনার দিন থেকে। প্যাকেজে খালি রাখলে শেষ তারিখ থাকবে না।',
                'back_percent' => 'গ্রাহক প্যাকেজ ছেড়ে দিলে না নেওয়া সেবার দামের এত ভাগ ফেরতের প্রস্তাব আসবে। তখন বদলানো যাবে।',
            ],
        ],
        'en' => [
            'title' => 'List of packages and cards',
            'singular' => 'Package or card',
            'fields' => [
                'kind' => 'Kind', 'name' => 'Name', 'name_en' => 'Name (English)', 'price' => 'Price', 'months' => 'Valid for how many months',
                'services_percent' => 'Off services (%)', 'goods_percent' => 'Off goods (%)', 'back_percent' => 'Part given back (%)', 'note' => 'Note', 'status' => 'Status',
            ],
            'options' => ['kind' => ['package' => 'Package', 'card' => 'Membership card'], 'status' => ['active' => 'Active', 'archived' => 'Off']],
            'help' => [
                'name' => 'For example: 10 facials',
                'months' => 'From the day it is bought. Left empty, a package has no last day.',
                'back_percent' => 'When a customer gives a package up, this part of what was not used is proposed to be given back. It can be changed then.',
            ],
        ],
    ],
    'examples' => [
        ['kind' => 'package', 'name' => 'নমুনা: ১০টা ফেসিয়াল', 'name_en' => 'Sample: 10 facials', 'price' => '8000', 'months' => '6', 'back_percent' => '100', 'status' => 'active'],
        ['kind' => 'card', 'name' => 'নমুনা: সোনালি কার্ড', 'name_en' => 'Sample: gold card', 'price' => '1000', 'months' => '12', 'services_percent' => '10', 'goods_percent' => '5', 'status' => 'active'],
    ],

    'menu' => false, // linked from /panel/salon_packages
];
