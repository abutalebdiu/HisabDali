<?php

// M36.07 AI usage metering and monthly limit: per-business overrides (SRS R1
// Part 5b M36.07, admin page PG-D18 tab "সীমা"; table ai_limit_overrides).
// A business's monthly limit is its active override, else the platform
// default ai.default_monthly_requests (BR-M36.07-02). One active override per
// business; a new one revokes the old one; history is never deleted
// (BR-M36.07-06). Generated with the hisab:crud generator (php /tmp/w/gen.php),
// then hand-edited (keep when regenerating): business picked by search; month
// fields (from / until) stored as first and last day; no edit or delete,
// only "সীমা তুলে নিন" (revoke) with a reason; confirm when the new limit is
// below this month's use (MSG-M36.07-10); audited admin.ai_limit.updated.

return [
    'model' => 'AiLimitOverride',
    'table' => 'ai_limit_overrides',
    'route' => 'ai_limits',
    'area' => 'admin',
    'module' => 'M36.07',
    'permission' => 'admin.settings',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'business_id' => ['type' => 'relation', 'model' => 'Business', 'table' => 'businesses', 'required' => true],
        'monthly_requests' => ['type' => 'integer', 'min' => 0, 'max' => 100000, 'required' => true, 'help' => true],
        'valid_from' => ['type' => 'date', 'required' => true],
        'valid_until' => ['type' => 'date', 'help' => true],
        'reason' => ['type' => 'text', 'max' => 250, 'required' => true, 'searchable' => true, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ব্যবসার AI সীমা',
            'singular' => 'সীমা',
            'fields' => [
                'business_id' => 'ব্যবসা',
                'monthly_requests' => 'মাসিক সীমা',
                'valid_from' => 'কোন মাস থেকে',
                'valid_until' => 'কোন মাস পর্যন্ত',
                'reason' => 'কারণ',
            ],
            'options' => [],
            'help' => [
                'monthly_requests' => 'মাসে কতটি AI এন্ট্রি করা যাবে। ০ দিলে এই ব্যবসায় AI বন্ধ থাকবে।',
                'valid_until' => 'খালি রাখলে যতদিন না তুলে নেন ততদিন চলবে।',
            ],
        ],
        'en' => [
            'title' => 'Business AI limits',
            'singular' => 'Limit',
            'fields' => [
                'business_id' => 'Business',
                'monthly_requests' => 'Monthly limit',
                'valid_from' => 'From month',
                'valid_until' => 'Until month',
                'reason' => 'Reason',
            ],
            'options' => [],
            'help' => [
                'monthly_requests' => 'How many AI entries a month. 0 blocks AI for this business.',
                'valid_until' => 'Leave empty to keep it until it is revoked.',
            ],
        ],
    ],

    'examples' => [
        ['monthly_requests' => 500, 'valid_from' => '2027-05-01', 'valid_until' => '2027-05-31', 'reason' => 'বোরো কাটার মাস, পাইলট পর্যবেক্ষণ'],
        ['monthly_requests' => 0, 'valid_from' => '2027-01-01', 'valid_until' => null, 'reason' => 'পাইলট থেকে সাময়িক বাদ'],
    ],
];
