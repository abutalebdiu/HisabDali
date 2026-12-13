<?php

// M26.07 A user's own data export (SRS R1 Part 5b M26.07). A person asks for
// a copy of their own data on "আমার তথ্য" (website /account/my-data); the
// Owner of a business asks for the whole business on /panel/data-exports
// with a code sent to the Owner's number. A background job builds the file
// (Excel, or a ZIP of Excel + CSV + JSON + README + manifest) on the private
// disk; the person downloads it through a signed link valid 10 minutes, at
// most 5 times, for 7 days. Admins only see the list (PG-D21) and may cancel
// or expire a request; they can never download one (FR-M26.07-16).
// Generated with: php artisan hisab:crud data_exports. Hand-added after
// generating (keep when regenerating): no add or edit for the admin; the
// person's and the Owner's pages are hand-written (routes/site, routes/panel);
// status flow, rate limits, signed links, purge job (Support/DataExports).

return [
    'model' => 'DataExport',
    'table' => 'data_exports',
    'route' => 'data_exports',
    'area' => 'admin',
    'module' => 'M26.07',
    'permission' => 'admin.user',
    'per_page' => 25,
    'order_by' => ['requested_at' => 'desc'],

    'fields' => [
        'scope' => ['type' => 'select', 'options' => ['personal', 'business', 'audit_log'], 'required' => true],
        'format' => ['type' => 'select', 'options' => ['xlsx', 'full'], 'required' => true, 'default' => 'full'],
        'language' => ['type' => 'select', 'options' => ['bn', 'en'], 'required' => true, 'default' => 'bn'],
        'status' => ['type' => 'select', 'options' => ['queued', 'running', 'ready', 'failed', 'cancelled', 'expired'], 'form' => false, 'default' => 'queued'],
        'file_name' => ['type' => 'text', 'max' => 120, 'form' => false, 'searchable' => true],
        'error_code' => ['type' => 'code', 'max' => 40, 'form' => false, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'তথ্যের ফাইল (এক্সপোর্ট)',
            'singular' => 'এক্সপোর্ট',
            'fields' => [
                'scope' => 'কোন তথ্য',
                'format' => 'ফাইলের ধরন',
                'language' => 'শিরোনামের ভাষা',
                'status' => 'অবস্থা',
                'file_name' => 'ফাইলের নাম',
                'error_code' => 'ভুলের কোড',
            ],
            'options' => [
                'scope' => ['personal' => 'নিজের তথ্য', 'business' => 'ব্যবসার সব তথ্য', 'audit_log' => 'অডিট লগ'],
                'format' => ['xlsx' => 'Excel', 'full' => 'সম্পূর্ণ (ZIP)'],
                'language' => ['bn' => 'বাংলা', 'en' => 'English'],
                'status' => ['queued' => 'অপেক্ষায়', 'running' => 'তৈরি হচ্ছে', 'ready' => 'তৈরি', 'failed' => 'হয়নি', 'cancelled' => 'বাতিল', 'expired' => 'মেয়াদ শেষ'],
            ],
            'help' => [],
        ],
        'en' => [
            'title' => 'Data files (exports)',
            'singular' => 'Export',
            'fields' => [
                'scope' => 'What to export',
                'format' => 'File type',
                'language' => 'Heading language',
                'status' => 'Status',
                'file_name' => 'File name',
                'error_code' => 'Error code',
            ],
            'options' => [
                'scope' => ['personal' => 'My own data', 'business' => 'Whole business', 'audit_log' => 'Audit log'],
                'format' => ['xlsx' => 'Excel', 'full' => 'Complete (ZIP)'],
                'language' => ['bn' => 'বাংলা', 'en' => 'English'],
                'status' => ['queued' => 'Queued', 'running' => 'Being made', 'ready' => 'Ready', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'expired' => 'Expired'],
            ],
            'help' => [],
        ],
    ],

    'examples' => [
        ['scope' => 'personal', 'format' => 'full', 'language' => 'bn'],
        ['scope' => 'business', 'format' => 'xlsx', 'language' => 'bn'],
    ],
];
