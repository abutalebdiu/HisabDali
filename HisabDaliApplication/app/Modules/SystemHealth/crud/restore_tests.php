<?php

// M26.02 Restore tests and DR drills (SRS R1 Part 5b M26.02, data
// dictionary "restore_tests", admin page PG-D23 "ব্যাকআপ" → "ড্রিল লিখুন").
// One row per restore of a backup: the monthly automated test, the
// quarterly DR drill, a real restore after an incident, or a file restore.
// It keeps which backup was used, the point it was restored to, the
// timings (start, data ready, service ready: RTO), the result of each check
// of BR-M26.02-06 (pass / fail / not run, a note for fail and not run; no
// amounts), the overall result, and the Super admin's sign-off.
// Generated with the hisab:crud generator (artisan was not available where
// it was built: php /tmp/w/gen.php), then hand-edited (keep when
// regenerating): times as timestamps typed as date and time, the checks
// list (jsonb), the result worked out from the checks and the 4-hour limit,
// no edit or delete (a failed test is final; a new test is a new row), the
// sign-off with the authenticator code (step-up), the incident link.

return [
    'model' => 'RestoreTest',
    'table' => 'restore_tests',
    'route' => 'restore_tests',
    'area' => 'admin',
    'module' => 'M26.02',
    'permission' => 'admin.audit',
    'menu' => false,
    'order_by' => ['started_at' => 'desc'],

    'fields' => [
        'kind' => ['type' => 'select', 'required' => true, 'options' => ['monthly_auto', 'dr_drill', 'incident_restore', 'file_restore'], 'default' => 'dr_drill'],
        'environment' => ['type' => 'select', 'required' => true, 'options' => ['isolated', 'staging', 'production'], 'default' => 'isolated'],
        'backup_label' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true, 'help' => true],
        'restore_point' => ['type' => 'text', 'max' => 30, 'required' => true, 'help' => true],
        'started_at' => ['type' => 'text', 'max' => 30, 'required' => true],
        'data_ready_at' => ['type' => 'text', 'max' => 30],
        'service_ready_at' => ['type' => 'text', 'max' => 30],
        'status' => ['type' => 'select', 'required' => true, 'options' => ['running', 'passed', 'failed'], 'default' => 'running'],
        'notes' => ['type' => 'longtext', 'max' => 2000, 'list' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'রিস্টোর পরীক্ষা',
            'singular' => 'রিস্টোর পরীক্ষা',
            'fields' => [
                'kind' => 'ধরন',
                'environment' => 'কোথায় ফেরানো হলো',
                'backup_label' => 'কোন ব্যাকআপ',
                'restore_point' => 'কোন মুহূর্তে ফেরানো',
                'started_at' => 'শুরু',
                'data_ready_at' => 'ডাটা প্রস্তুত',
                'service_ready_at' => 'সেবা চালু',
                'status' => 'ফল',
                'notes' => 'মন্তব্য',
            ],
            'options' => [
                'kind' => ['monthly_auto' => 'মাসিক স্বয়ংক্রিয় পরীক্ষা', 'dr_drill' => 'DR ড্রিল', 'incident_restore' => 'ঘটনার পর রিস্টোর', 'file_restore' => 'ফাইল রিস্টোর'],
                'environment' => ['isolated' => 'আলাদা (পরে মুছে ফেলা হবে)', 'staging' => 'স্টেজিং', 'production' => 'আসল সার্ভার'],
                'status' => ['running' => 'চলছে', 'passed' => 'সফল', 'failed' => 'ব্যর্থ'],
            ],
            'help' => [
                'backup_label' => 'ব্যাকআপ টুল যে নাম দেয়।',
                'restore_point' => 'ডাটা কোন সময়ের অবস্থায় ফেরানো হলো। ভবিষ্যতের সময় হবে না।',
            ],
        ],
        'en' => [
            'title' => 'Restore tests',
            'singular' => 'Restore test',
            'fields' => [
                'kind' => 'Kind',
                'environment' => 'Where restored',
                'backup_label' => 'Backup used',
                'restore_point' => 'Restored to',
                'started_at' => 'Started',
                'data_ready_at' => 'Data ready',
                'service_ready_at' => 'Service ready',
                'status' => 'Result',
                'notes' => 'Notes',
            ],
            'options' => [
                'kind' => ['monthly_auto' => 'Monthly automated test', 'dr_drill' => 'DR drill', 'incident_restore' => 'Restore after an incident', 'file_restore' => 'File restore'],
                'environment' => ['isolated' => 'Isolated (thrown away)', 'staging' => 'Staging', 'production' => 'Production'],
                'status' => ['running' => 'Running', 'passed' => 'Passed', 'failed' => 'Failed'],
            ],
            'help' => [
                'backup_label' => 'The name the backup tool reports.',
                'restore_point' => 'The moment the data was brought back to. Not in the future.',
            ],
        ],
    ],

    'examples' => [
        ['kind' => 'monthly_auto', 'environment' => 'isolated', 'backup_label' => 'base-2027-01-03-0200', 'restore_point' => '2027-01-02 21:37:00', 'started_at' => '2027-01-03 04:00:12', 'data_ready_at' => '2027-01-03 05:12:40', 'service_ready_at' => '2027-01-03 05:48:31', 'status' => 'passed', 'notes' => 'সব যাচাই ঠিক আছে।'],
        ['kind' => 'dr_drill', 'environment' => 'staging', 'backup_label' => 'base-2026-12-20-0200', 'restore_point' => '2026-12-19 23:00:00', 'started_at' => '2026-12-20 10:00:00', 'data_ready_at' => '2026-12-20 12:30:00', 'service_ready_at' => '2026-12-20 14:20:00', 'status' => 'failed', 'notes' => 'সেবা চালু হতে ৪ ঘণ্টার বেশি লেগেছে।'],
    ],
];
