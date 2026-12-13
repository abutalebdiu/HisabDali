<?php

// M02.05 Audit log (SRS R1 Part 2a M02.05, Part 1 §3.0.14; admin page PG-D20
// "অডিট লগ", business page "কে কী বদলেছে" in the panel).
// Who did what and when: one row per event, never changed or deleted
// (FR-AUD-02: model guards plus a PostgreSQL trigger). Other code writes
// rows with App\Support\Audit\Audit::record(); secrets are never written
// and mobile numbers keep only the last 4 digits (FR-M02.05-04).
// Generated with: php artisan hisab:crud audit_log. Hand-added after
// generating (keep when regenerating): bigint id and the append-only table
// (migration written by hand), no add, edit or delete; filters by date
// range (at most 366 days), kind of event, admin / business / system and a
// search; a panel page for the business's own events (owner and manager,
// core.business.audit_log.view); business events written by members hide
// their changes from admins without admin.business.view_books (OI-17).

return [
    'model' => 'AuditLog',
    // Written by every module, so the model stays in app/Models.
    'shared_model' => true,
    'table' => 'audit_logs',
    'route' => 'audit_log',
    'area' => 'admin',
    'permission' => 'admin.audit',
    'module' => 'M02.05',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'event' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'actor_type' => ['type' => 'select', 'required' => true, 'options' => ['user', 'admin', 'system', 'ai']],
        'actor_name' => ['type' => 'text', 'max' => 100, 'searchable' => true],
        'subject_type' => ['type' => 'text', 'max' => 40],
        'subject_label' => ['type' => 'text', 'max' => 150, 'searchable' => true, 'list' => false],
        'summary' => ['type' => 'text', 'max' => 500, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'অডিট লগ',
            'singular' => 'ঘটনা',
            'fields' => [
                'event' => 'কাজ',
                'actor_type' => 'কে',
                'actor_name' => 'যিনি করেছেন',
                'subject_type' => 'কিসের উপর',
                'subject_label' => 'রেকর্ড',
                'summary' => 'বিবরণ',
            ],
            'options' => [
                'actor_type' => ['user' => 'ব্যবহারকারী', 'admin' => 'অ্যাডমিন', 'system' => 'সিস্টেম', 'ai' => 'এআই'],
            ],
            'help' => [],
        ],
        'en' => [
            'title' => 'Audit log',
            'singular' => 'Event',
            'fields' => [
                'event' => 'Action',
                'actor_type' => 'Who',
                'actor_name' => 'Done by',
                'subject_type' => 'On what',
                'subject_label' => 'Record',
                'summary' => 'Summary',
            ],
            'options' => [
                'actor_type' => ['user' => 'User', 'admin' => 'Admin', 'system' => 'System', 'ai' => 'AI'],
            ],
            'help' => [],
        ],
    ],

    'examples' => [
        ['event' => 'admin.user.locked', 'actor_type' => 'admin', 'actor_name' => 'নাসির আহমেদ', 'subject_type' => 'user', 'subject_label' => 'রহিম উদ্দিন', 'summary' => 'রহিম উদ্দিন-এর অ্যাকাউন্ট বন্ধ করা হয়েছে'],
        ['event' => 'core.business.member.invited', 'actor_type' => 'user', 'actor_name' => 'রহিম উদ্দিন', 'subject_type' => 'membership', 'subject_label' => 'সেলিম মিয়া', 'summary' => 'সেলিম মিয়াকে কর্মী হিসেবে আমন্ত্রণ'],
    ],
];
