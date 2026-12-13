<?php

// M24.02 Users (SRS R1 Part 2b M24.02, admin page PG-D04 "ব্যবহারকারী").
// Every account on HisabDali (app/Models/User). Operations and Support find
// a person by name or full mobile number, see their businesses and
// memberships, and Operations or Super lock, unlock or sign them out.
// Mobile numbers are masked (last 4 digits); the full number needs
// admin.user.reveal_mobile, a fresh authenticator code and a reason, and is
// written to the audit log (FR-M24.02-02, OI-55). No admin sees a
// business's books (FR-M24.02-09, OI-17).
// Generated with: php artisan hisab:crud users. Hand-added after generating
// (keep when regenerating): no add, edit or delete (people sign up
// themselves); lock / unlock / sign out / reveal actions with a reason
// (10-250 characters) and an audit entry; status tabs and "new today";
// nobody acts on their own account (FR-M24.02-08).

return [
    'model' => 'User',
    // Every module uses it, so the model stays in app/Models.
    'shared_model' => true,
    'table' => 'users',
    'route' => 'users',
    'area' => 'admin',
    'permission' => 'admin.user',
    'module' => 'M24.02',
    'per_page' => 25,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'name' => ['type' => 'name', 'required' => true, 'searchable' => true],
        // Shown masked; searched by the whole number only (BR-M24.02-01).
        'mobile' => ['type' => 'mobile', 'required' => true, 'unique' => true, 'searchable' => true],
        'district' => ['type' => 'code', 'max' => 30, 'list' => false],
        'upazila' => ['type' => 'text', 'max' => 60, 'list' => false],
        'status' => ['type' => 'select', 'options' => ['active', 'locked', 'deleted'], 'form' => false, 'default' => 'active'],
        // Why the account was locked; kept on the user and in the audit log.
        'locked_reason' => ['type' => 'text', 'max' => 250, 'form' => false, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ব্যবহারকারী',
            'singular' => 'ব্যবহারকারী',
            'fields' => [
                'name' => 'নাম',
                'mobile' => 'মোবাইল নম্বর',
                'district' => 'জেলা',
                'upazila' => 'উপজেলা',
                'status' => 'অবস্থা',
                'locked_reason' => 'বন্ধের কারণ',
            ],
            'options' => [
                'status' => ['active' => 'চালু', 'locked' => 'বন্ধ', 'deleted' => 'মুছে ফেলা'],
            ],
            'help' => [],
        ],
        'en' => [
            'title' => 'Users',
            'singular' => 'User',
            'fields' => [
                'name' => 'Name',
                'mobile' => 'Mobile number',
                'district' => 'District',
                'upazila' => 'Upazila',
                'status' => 'Status',
                'locked_reason' => 'Lock reason',
            ],
            'options' => [
                'status' => ['active' => 'Active', 'locked' => 'Locked', 'deleted' => 'Deleted'],
            ],
            'help' => [],
        ],
    ],

    'examples' => [
        ['name' => 'রহিম উদ্দিন', 'mobile' => '01711000001', 'district' => 'bogura', 'upazila' => 'শিবগঞ্জ'],
        ['name' => 'সেলিম মিয়া', 'mobile' => '01811000002', 'district' => 'dhaka', 'upazila' => 'সাভার'],
    ],
];
