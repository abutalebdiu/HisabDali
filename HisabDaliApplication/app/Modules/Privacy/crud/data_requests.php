<?php

// M26.04 Data requests (SRS R1 Part 2b M26.04 data delete; admin page PG-D21
// "ডাটা অনুরোধ", here /admin/data-requests). A person asks for a copy of
// their data or for some of their data to be deleted; Operations works the
// queue: received → in progress → done, or refused with a reason. Each kind
// has a due date (received + days from config). Whole-account deletion runs
// by itself after 30 days (M01.05, AccountSecurity) and is listed read-only
// on the same page.
// Generated with: php artisan hisab:crud data_requests. Hand-added after
// generating (keep when regenerating): no add, edit or delete for the admin;
// URL /admin/data-requests; start, done and refuse buttons with notes; due
// date and "late" mark; numbers masked; the person sends requests from
// "আমার সম্মতি" (routes/site/privacy.php).

return [
    'model' => 'DataRequest',
    'table' => 'data_requests',
    'route' => 'data_requests',
    'area' => 'admin',
    'module' => 'M26.04',
    'permission' => 'admin.user',
    'per_page' => 25,
    'order_by' => ['due_at' => 'asc'],

    'fields' => [
        'request_type' => ['type' => 'select', 'options' => ['export', 'delete'], 'required' => true],
        'status' => ['type' => 'select', 'options' => ['received', 'in_progress', 'done', 'refused'], 'form' => false, 'default' => 'received'],
        'note' => ['type' => 'longtext', 'max' => 500, 'searchable' => true],
        'due_at' => ['type' => 'plan_date', 'form' => false],
        'decision_note' => ['type' => 'longtext', 'max' => 500, 'form' => false, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ডাটা অনুরোধ',
            'singular' => 'অনুরোধ',
            'fields' => [
                'request_type' => 'ধরন',
                'status' => 'অবস্থা',
                'note' => 'ব্যবহারকারীর কথা',
                'due_at' => 'শেষ তারিখ',
                'decision_note' => 'আমাদের নোট',
            ],
            'options' => [
                'request_type' => ['export' => 'তথ্যের কপি', 'delete' => 'তথ্য মোছা'],
                'status' => ['received' => 'পেয়েছি', 'in_progress' => 'কাজ চলছে', 'done' => 'সম্পন্ন', 'refused' => 'করা যাবে না'],
            ],
            'help' => [],
        ],
        'en' => [
            'title' => 'Data requests',
            'singular' => 'Request',
            'fields' => [
                'request_type' => 'Kind',
                'status' => 'Status',
                'note' => "Person's note",
                'due_at' => 'Due date',
                'decision_note' => 'Our note',
            ],
            'options' => [
                'request_type' => ['export' => 'Copy of data', 'delete' => 'Delete data'],
                'status' => ['received' => 'Received', 'in_progress' => 'In progress', 'done' => 'Done', 'refused' => 'Refused'],
            ],
            'help' => [],
        ],
    ],

    'examples' => [
        ['request_type' => 'export', 'note' => 'আমার সব হিসাবের কপি চাই।'],
        ['request_type' => 'delete', 'note' => 'আমার পুরনো প্রোফাইল ছবি মুছে দিন।'],
    ],
];
