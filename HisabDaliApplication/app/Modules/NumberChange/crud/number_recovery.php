<?php

// M01.06 Mobile number change and recycled-SIM protection (SRS R1 Part 2a
// M01.06; admin review in PG-D04 "নিরাপত্তা অনুরোধ", here its own page
// /admin/number-recovery). Rows of account_security_requests: a number change
// on hold (path B, 72 hours), a review to get an account back after the old
// SIM is lost (dormant_recovery), and the release of a recycled number
// (number_release). Support or Operations approve or reject a review with
// the checks that passed (BR-M01.06-04).
// Generated with: php artisan hisab:crud number_recovery. Hand-added after
// generating (keep when regenerating): no add, edit or delete for the admin;
// URL /admin/number-recovery; approve and reject with a note of 10–500
// characters and the reviewer's checklist; numbers shown masked; the
// person's own pages (routes/site/number_change.php): change number with
// codes to the old and new number, the 72-hour hold with cancel, and the
// public recovery and release forms.

return [
    'model' => 'AccountSecurityRequest',
    'table' => 'account_security_requests',
    'route' => 'number_recovery',
    'area' => 'admin',
    'module' => 'M01.06',
    'permission' => 'admin.user',
    'per_page' => 25,
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'request_type' => ['type' => 'select', 'options' => ['mobile_change', 'dormant_recovery', 'number_release'], 'required' => true],
        'status' => ['type' => 'select', 'options' => ['pending', 'approved', 'rejected', 'cancelled', 'completed', 'expired'], 'form' => false, 'default' => 'pending'],
        'new_mobile' => ['type' => 'mobile', 'required' => true],
        'claim_note' => ['type' => 'longtext', 'max' => 500, 'searchable' => true],
        'review_note' => ['type' => 'longtext', 'max' => 500, 'form' => false, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'নম্বর ফেরত ও বদলের অনুরোধ',
            'singular' => 'অনুরোধ',
            'fields' => [
                'request_type' => 'ধরন',
                'status' => 'অবস্থা',
                'new_mobile' => 'নতুন নম্বর',
                'claim_note' => 'আবেদনকারীর কথা',
                'review_note' => 'যাচাইয়ের নোট',
            ],
            'options' => [
                'request_type' => ['mobile_change' => 'নম্বর বদল (৭২ ঘণ্টা অপেক্ষা)', 'dormant_recovery' => 'পুরনো সিম নেই, অ্যাকাউন্ট ফেরত', 'number_release' => 'পুনরায় বিক্রি হওয়া নম্বর ছাড়ানো'],
                'status' => ['pending' => 'অপেক্ষায়', 'approved' => 'অনুমোদিত', 'rejected' => 'বাতিল', 'cancelled' => 'ফিরিয়ে নেওয়া', 'completed' => 'সম্পন্ন', 'expired' => 'মেয়াদ শেষ'],
            ],
            'help' => [],
        ],
        'en' => [
            'title' => 'Number recovery and change requests',
            'singular' => 'Request',
            'fields' => [
                'request_type' => 'Kind',
                'status' => 'Status',
                'new_mobile' => 'New number',
                'claim_note' => 'What the person wrote',
                'review_note' => 'Review note',
            ],
            'options' => [
                'request_type' => ['mobile_change' => 'Number change (72-hour hold)', 'dormant_recovery' => 'Old SIM lost, get account back', 'number_release' => 'Release a recycled number'],
                'status' => ['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled', 'completed' => 'Completed', 'expired' => 'Expired'],
            ],
            'help' => [],
        ],
    ],

    'examples' => [
        ['request_type' => 'dormant_recovery', 'new_mobile' => '01711000003', 'claim_note' => 'আমার ব্যবসার নাম রহিম খামার, গ্রাম কাঠগড়া।'],
        ['request_type' => 'number_release', 'new_mobile' => '01811000004', 'claim_note' => 'এই নম্বর গত মাসে কিনেছি।'],
    ],
];
