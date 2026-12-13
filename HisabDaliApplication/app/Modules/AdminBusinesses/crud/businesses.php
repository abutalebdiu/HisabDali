<?php

// M24.02 Businesses (SRS R1 Part 2b M24.02, admin page PG-D05 "ব্যবসা").
// Every business on HisabDali (app/Models/Business). Operations and Support
// find a business by name, owner's full mobile number or ID, filter by type,
// status (trial, active, suspended, closed) and district, and see the
// owner (masked), staff, modules switched on, trial days left and record
// counts. Operations or Super suspend or restore it with a reason.
// Books (amounts, vouchers, balances, dues) are never shown (FR-M24.02-09, OI-17).
// Generated with: php artisan hisab:crud businesses. Hand-added after
// generating (keep when regenerating): no add, edit or delete (owners make
// their businesses); suspend / restore with a reason and an audit entry;
// "trial" is worked out from trial_ends_on; a closed business is read only
// (FR-M24.02-12).

return [
    'model' => 'Business',
    // Every module uses it, so the model stays in app/Models.
    'shared_model' => true,
    'table' => 'businesses',
    'route' => 'businesses',
    'area' => 'admin',
    'permission' => 'admin.business',
    'module' => 'M24.02',
    'per_page' => 25,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true],
        // A business type code from the website list (retail, farm, ...).
        'type' => ['type' => 'code', 'max' => 30, 'required' => true],
        'district' => ['type' => 'code', 'max' => 30, 'required' => true],
        'upazila' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'status' => ['type' => 'select', 'options' => ['active', 'suspended', 'closed'], 'form' => false, 'default' => 'active'],
        // Why the business was suspended; kept on the business and in the audit log.
        'suspended_reason' => ['type' => 'text', 'max' => 250, 'form' => false, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ব্যবসা',
            'singular' => 'ব্যবসা',
            'fields' => [
                'name' => 'ব্যবসার নাম',
                'type' => 'ব্যবসার ধরন',
                'district' => 'জেলা',
                'upazila' => 'উপজেলা',
                'status' => 'অবস্থা',
                'suspended_reason' => 'স্থগিতের কারণ',
            ],
            'options' => [
                'status' => ['active' => 'চালু', 'suspended' => 'স্থগিত', 'closed' => 'বন্ধ'],
            ],
            'help' => [],
        ],
        'en' => [
            'title' => 'Businesses',
            'singular' => 'Business',
            'fields' => [
                'name' => 'Business name',
                'type' => 'Business type',
                'district' => 'District',
                'upazila' => 'Upazila',
                'status' => 'Status',
                'suspended_reason' => 'Suspension reason',
            ],
            'options' => [
                'status' => ['active' => 'Active', 'suspended' => 'Suspended', 'closed' => 'Closed'],
            ],
            'help' => [],
        ],
    ],

    'examples' => [
        ['name' => 'রহিম খামার', 'type' => 'farm', 'district' => 'bogura', 'upazila' => 'শিবগঞ্জ'],
        ['name' => 'করিম স্টোর', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার'],
    ],
];
