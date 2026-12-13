<?php

// M24.12 Free SMS grants (SRS R1 Part 7 §7.9 "Free grant", BR-M24.12-02).
// For a pilot or a promotion the admin adds SMS to one business's balance
// for free, with a reason. The SMS are added at once through
// App\Modules\Sms\Support\SmsWallet::credit (reason "grant") and the grant
// is audited (platform.billing.sms_grant.created).
// Generated with: php artisan hisab:crud sms_grants (by php /tmp/w/gen.php in
// the build box). Hand-added after generating (keep when regenerating): no
// edit and no delete (a grant is a log); the business is picked by a search;
// the wallet credit and the audit in one transaction.

return [
    'model' => 'SmsGrant',
    'table' => 'sms_grants',
    'route' => 'sms_grants',
    'area' => 'admin',
    'module' => 'M24.12',
    'permission' => 'admin.sms',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'business_id' => ['type' => 'relation', 'model' => 'Business', 'table' => 'businesses', 'required' => true, 'editable' => false],
        'sms_count' => ['type' => 'integer', 'min' => 1, 'max' => 100000, 'required' => true, 'editable' => false],
        'reason' => ['type' => 'text', 'min' => 3, 'max' => 200, 'required' => true, 'editable' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বিনা মূল্যে SMS',
            'singular' => 'বিনা মূল্যের SMS',
            'fields' => [
                'business_id' => 'কোন ব্যবসা',
                'sms_count' => 'কয়টি',
                'reason' => 'কেন',
            ],
            'options' => [],
        ],
        'en' => [
            'title' => 'Free SMS',
            'singular' => 'Free SMS',
            'fields' => [
                'business_id' => 'Business',
                'sms_count' => 'How many',
                'reason' => 'Reason',
            ],
            'options' => [],
        ],
    ],

    'examples' => [
        ['sms_count' => 100, 'reason' => 'পাইলটে যোগ দেওয়ার জন্য'],
        ['sms_count' => 50, 'reason' => 'ঈদের অফার'],
    ],

    'menu' => false,
];
