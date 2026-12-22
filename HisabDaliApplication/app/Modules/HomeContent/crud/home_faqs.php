<?php

// M24.06 Questions and answers on the front pages: the website's (/), the
// shop's (/shop) or both, in the order the admin gives.
// Generated with: php artisan hisab:crud home_faqs. Hand-added after
// generating (keep when regenerating): audit, the two keys of these pages
// (admin.shop_front.view and .update), the list for the front pages.

return [
    'model' => 'HomeFaq',
    'table' => 'home_faqs',
    'route' => 'home_faqs',
    'area' => 'admin',
    'module' => 'M24.06',
    'permission' => 'admin.shop_front',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'question_bn' => 'asc'],

    'fields' => [
        'question_bn' => ['type' => 'text', 'max' => 200, 'required' => true, 'searchable' => true],
        'question_en' => ['type' => 'text', 'max' => 200, 'required' => true, 'searchable' => true, 'list' => false],
        'answer_bn' => ['type' => 'longtext', 'max' => 1000, 'required' => true, 'list' => false],
        'answer_en' => ['type' => 'longtext', 'max' => 1000, 'required' => true, 'list' => false],
        'place' => ['type' => 'select', 'options' => ['both', 'site', 'shop'], 'required' => true, 'default' => 'both'],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'required' => true, 'default' => 10, 'help' => true],
        'is_active' => ['type' => 'boolean', 'default' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'হোম পাতার প্রশ্ন ও উত্তর',
            'singular' => 'প্রশ্ন',
            'fields' => [
                'question_bn' => 'প্রশ্ন (বাংলা)', 'question_en' => 'প্রশ্ন (ইংরেজি)', 'answer_bn' => 'উত্তর (বাংলা)', 'answer_en' => 'উত্তর (ইংরেজি)',
                'place' => 'কোথায় দেখাবে', 'sort' => 'ক্রম', 'is_active' => 'চালু',
            ],
            'options' => ['place' => ['both' => 'দুই জায়গাতেই', 'site' => 'ওয়েবসাইটের হোম পাতা', 'shop' => 'দোকানের প্রথম পাতা']],
            'help' => ['sort' => 'ছোট নম্বর আগে দেখায়।'],
        ],
        'en' => [
            'title' => 'Questions and answers of the front pages',
            'singular' => 'Question',
            'fields' => [
                'question_bn' => 'Question (Bangla)', 'question_en' => 'Question (English)', 'answer_bn' => 'Answer (Bangla)', 'answer_en' => 'Answer (English)',
                'place' => 'Where it shows', 'sort' => 'Order', 'is_active' => 'On',
            ],
            'options' => ['place' => ['both' => 'In both places', 'site' => 'Front page of the website', 'shop' => 'Front page of the shop']],
            'help' => ['sort' => 'The smaller number shows first.'],
        ],
    ],

    'examples' => [
        ['question_bn' => 'টাকা কখন দেব?', 'question_en' => 'When do I pay?', 'answer_bn' => 'পণ্য হাতে পেয়ে টাকা দেবেন।', 'answer_en' => 'You pay when you have the goods.', 'place' => 'shop', 'sort' => 10, 'is_active' => true],
        ['question_bn' => 'হিসাব কি অন্য কেউ দেখবে?', 'question_en' => 'Can anybody else see my books?', 'answer_bn' => 'না। আপনি যাঁকে অনুমতি দেবেন শুধু তিনি দেখবেন।', 'answer_en' => 'No. Only the people you allow.', 'place' => 'site', 'sort' => 20, 'is_active' => true],
    ],
];
