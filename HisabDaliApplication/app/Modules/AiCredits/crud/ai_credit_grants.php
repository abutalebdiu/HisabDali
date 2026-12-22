<?php

// M32.07 AI credit given or corrected by the admin. "grant" adds credit for
// free (a pilot, an offer, an apology); "correction" adds or takes credit
// that was wrong, never below 0. Both need a reason and are done at once.
// Generated with: php artisan hisab:crud ai_credit_grants. Hand-added after
// generating (keep when regenerating): no edit and no delete (it is a log);
// the business is found by a search; the credit book entry and the audit in
// one transaction.

return [
    'model' => 'AiCreditGrant',
    'table' => 'ai_credit_grants',
    'route' => 'ai_credit_grants',
    'area' => 'admin',
    'module' => 'M32.07',
    'permission' => 'admin.billing',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'business_id' => ['type' => 'relation', 'model' => 'Business', 'table' => 'businesses', 'required' => true, 'editable' => false],
        'kind' => ['type' => 'select', 'options' => ['grant', 'add', 'take'], 'required' => true, 'default' => 'grant', 'editable' => false],
        'credits' => ['type' => 'integer', 'min' => 1, 'max' => 10000, 'required' => true, 'editable' => false],
        'reason' => ['type' => 'text', 'min' => 3, 'max' => 200, 'required' => true, 'editable' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বিনা মূল্যে ও সংশোধন',
            'singular' => 'AI ক্রেডিট দেওয়া বা সংশোধন',
            'fields' => [
                'business_id' => 'কোন ব্যবসা',
                'kind' => 'কী করবেন',
                'credits' => 'কয়টি ক্রেডিট',
                'reason' => 'কেন',
            ],
            'options' => [
                'kind' => ['grant' => 'বিনা মূল্যে দিন', 'add' => 'সংশোধন: যোগ করুন', 'take' => 'সংশোধন: কেটে নিন'],
            ],
        ],
        'en' => [
            'title' => 'Free credit and corrections',
            'singular' => 'AI credit given or corrected',
            'fields' => [
                'business_id' => 'Business',
                'kind' => 'What to do',
                'credits' => 'Credits',
                'reason' => 'Reason',
            ],
            'options' => [
                'kind' => ['grant' => 'Give for free', 'add' => 'Correction: add', 'take' => 'Correction: take away'],
            ],
        ],
    ],

    'examples' => [
        ['kind' => 'grant', 'credits' => 50, 'reason' => 'পাইলটে যোগ দেওয়ার জন্য'],
        ['kind' => 'take', 'credits' => 20, 'reason' => 'ভুলে দুবার দেওয়া হয়েছিল'],
    ],

    'menu' => false,
];
