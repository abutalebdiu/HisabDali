<?php

// M24.12 Masking sender ID (SRS R1 Part 7 §7.9 "Sender ID (masking)
// review", G11, OI-181). A business applies from the panel for its own
// sender name (3 to 11 English letters, digits and spaces, at least one
// letter) with its papers; the HisabDali admin approves or rejects it with
// a reason.
// Generated with: php artisan hisab:crud sms_sender_ids (by php /tmp/w/gen.php
// in the build box). Hand-added after generating (keep when regenerating):
// no add, edit or delete for the admin; a queue by status with approve and
// reject; the panel form (routes/panel/sms_sender_ids.php) with 1 to 5 files;
// one open application per business; an approved ID is unique on the
// platform; every decision audited.

return [
    'model' => 'SmsSenderId',
    'table' => 'sms_sender_ids',
    'route' => 'sms_sender_ids',
    'area' => 'admin',
    'module' => 'M24.12',
    'permission' => 'admin.sms',
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'sender_id' => ['type' => 'text', 'min' => 3, 'max' => 11, 'required' => true, 'searchable' => true],
        'status' => ['type' => 'select', 'options' => ['pending', 'approved', 'rejected'], 'form' => false, 'default' => 'pending'],
        'reject_reason' => ['type' => 'text', 'min' => 3, 'max' => 200, 'form' => false, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'নিজের নামে SMS (Sender ID)',
            'singular' => 'Sender ID',
            'fields' => [
                'sender_id' => 'Sender ID',
                'status' => 'অবস্থা',
                'reject_reason' => 'কেন বাতিল',
            ],
            'options' => [
                'status' => ['pending' => 'অপেক্ষায়', 'approved' => 'অনুমোদিত', 'rejected' => 'বাতিল'],
            ],
        ],
        'en' => [
            'title' => 'Own sender name (Sender ID)',
            'singular' => 'Sender ID',
            'fields' => [
                'sender_id' => 'Sender ID',
                'status' => 'Status',
                'reject_reason' => 'Why rejected',
            ],
            'options' => [
                'status' => ['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected'],
            ],
        ],
    ],

    'examples' => [
        ['sender_id' => 'RAHIM TRD'],
        ['sender_id' => 'KARIM SHOP'],
    ],

    'menu' => false,
];
