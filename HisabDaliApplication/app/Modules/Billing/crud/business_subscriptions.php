<?php

// M32.10 Trial and subscription per business (SRS R1 Part 7 §7.14,
// BR-M32.10-01 to -03). One row per business: trial dates, status
// (trial, active, grace, limited, closed), plan and paid-until date.
// Generated with: php artisan hisab:crud business_subscriptions (by php
// /tmp/w/gen.php in the build box). Hand-added after generating (keep when
// regenerating): no add, edit or delete (rows are made by
// App\Modules\Billing\Support\Subscriptions); status changes only by the
// daily job, a payment, closing the business or the admin's trial
// extension (BR-M32.10-03); filters by status and "trial ends within";
// the extension form (new end date after the current end, at most today +
// 365 days, only in trial or grace, with a reason; audited).

return [
    'model' => 'BusinessSubscription',
    'table' => 'business_subscriptions',
    'route' => 'business_subscriptions',
    'area' => 'admin',
    'module' => 'M32.10',
    'permission' => 'admin.billing',
    'order_by' => ['trial_ends_on' => 'asc'],

    'fields' => [
        'business_id' => ['type' => 'relation', 'model' => 'Business', 'table' => 'businesses', 'required' => true, 'editable' => false],
        'status' => ['type' => 'select', 'options' => ['trial', 'active', 'grace', 'limited', 'closed'], 'required' => true, 'default' => 'trial', 'form' => false],
        'trial_starts_on' => ['type' => 'plan_date', 'required' => false, 'form' => false],
        'trial_ends_on' => ['type' => 'plan_date', 'required' => false],
        'plan' => ['type' => 'code', 'max' => 30, 'required' => false, 'searchable' => true, 'form' => false],
        'paid_until' => ['type' => 'plan_date', 'required' => false, 'form' => false],
        'grace_ends_on' => ['type' => 'plan_date', 'required' => false, 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ব্যবসার ট্রায়াল ও ফি',
            'singular' => 'ব্যবসার ফি-র অবস্থা',
            'fields' => [
                'business_id' => 'ব্যবসা',
                'status' => 'অবস্থা',
                'trial_starts_on' => 'ট্রায়াল শুরু',
                'trial_ends_on' => 'ট্রায়াল শেষ',
                'plan' => 'প্ল্যান',
                'paid_until' => 'টাকা দেওয়া আছে যতদিন',
                'grace_ends_on' => 'বাড়তি সময় শেষ',
            ],
            'options' => [
                'status' => ['trial' => 'ট্রায়াল', 'active' => 'চালু', 'grace' => 'বাড়তি সময়', 'limited' => 'সীমিত', 'closed' => 'বন্ধ'],
            ],
        ],
        'en' => [
            'title' => 'Business trials and fees',
            'singular' => 'Business fee status',
            'fields' => [
                'business_id' => 'Business',
                'status' => 'Status',
                'trial_starts_on' => 'Trial starts',
                'trial_ends_on' => 'Trial ends',
                'plan' => 'Plan',
                'paid_until' => 'Paid until',
                'grace_ends_on' => 'Grace ends',
            ],
            'options' => [
                'status' => ['trial' => 'Trial', 'active' => 'Active', 'grace' => 'Grace', 'limited' => 'Limited', 'closed' => 'Closed'],
            ],
        ],
    ],

    'examples' => [
        ['status' => 'trial', 'trial_ends_on' => '2027-01-12'],
        ['status' => 'grace', 'trial_ends_on' => '2026-12-10'],
    ],

    'menu' => false,
];
