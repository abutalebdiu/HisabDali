<?php

// M26.02 Backup runs (SRS R1 Part 5b M26.02, admin page PG-D23 "ব্যাকআপ").
// One row per backup the hosting made (a nightly base backup, a WAL
// archive report, a copy of the files) or that the stand-in command ran:
// when it started and finished, how big it is, its SHA-256 checksum, a
// label of where it is kept, and whether it worked. The backup itself is
// done by the hosting (pg_dump, managed point-in-time recovery or the
// cloud's snapshot), never by a web page. No database password, URL or
// storage key is ever written here.
// Generated with the hisab:crud generator (artisan was not available where
// it was built: php /tmp/w/gen.php), then hand-edited (keep when
// regenerating): list only (no add, edit or delete page; rows come from
// App\Modules\SystemHealth\Support\BackupRuns), times as timestamps, size
// as bigint, the status tabs and the age warning on the list.

return [
    'model' => 'BackupRun',
    'table' => 'backup_runs',
    'route' => 'backup_runs',
    'area' => 'admin',
    'module' => 'M26.02',
    'permission' => 'admin.audit',
    'menu' => false,
    'order_by' => ['started_at' => 'desc'],

    'fields' => [
        'kind' => ['type' => 'select', 'required' => true, 'options' => ['base', 'wal', 'files'], 'default' => 'base'],
        'status' => ['type' => 'select', 'required' => true, 'options' => ['running', 'ok', 'failed'], 'default' => 'running'],
        'backup_label' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true, 'help' => true],
        'location_label' => ['type' => 'text', 'max' => 100, 'searchable' => true, 'help' => true],
        'size_bytes' => ['type' => 'integer', 'min' => 0, 'max' => 2147483647],
        'checksum' => ['type' => 'text', 'max' => 64, 'list' => false, 'help' => true],
        'source' => ['type' => 'select', 'required' => true, 'options' => ['hosting', 'command', 'manual'], 'default' => 'hosting'],
        'started_at' => ['type' => 'text', 'max' => 30, 'required' => true],
        'finished_at' => ['type' => 'text', 'max' => 30],
        'error_code' => ['type' => 'text', 'max' => 60, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ব্যাকআপ',
            'singular' => 'ব্যাকআপ',
            'fields' => [
                'kind' => 'ধরন',
                'status' => 'অবস্থা',
                'backup_label' => 'ব্যাকআপের নাম',
                'location_label' => 'কোথায় রাখা',
                'size_bytes' => 'আকার',
                'checksum' => 'চেকসাম (SHA-256)',
                'source' => 'কে লিখেছে',
                'started_at' => 'শুরু',
                'finished_at' => 'শেষ',
                'error_code' => 'ত্রুটির কোড',
            ],
            'options' => [
                'kind' => ['base' => 'পূর্ণ ব্যাকআপ', 'wal' => 'লগ (WAL) পাঠানো', 'files' => 'ফাইলের কপি'],
                'status' => ['running' => 'চলছে', 'ok' => 'ঠিক আছে', 'failed' => 'ব্যর্থ'],
                'source' => ['hosting' => 'হোস্টিংয়ের রিপোর্ট', 'command' => 'সার্ভারের কমান্ড', 'manual' => 'হাতে লেখা'],
            ],
            'help' => [
                'backup_label' => 'ব্যাকআপ টুল যে নাম দেয়, যেমন base-2027-01-03-0200।',
                'location_label' => 'শুধু একটি নাম, যেমন "প্রধান স্টোরেজ"। ঠিকানা, পাসওয়ার্ড বা চাবি লিখবেন না।',
                'checksum' => 'ব্যাকআপ ফাইলের SHA-256, ৬৪টি অক্ষর।',
            ],
        ],
        'en' => [
            'title' => 'Backups',
            'singular' => 'Backup',
            'fields' => [
                'kind' => 'Kind',
                'status' => 'Status',
                'backup_label' => 'Backup label',
                'location_label' => 'Kept at',
                'size_bytes' => 'Size',
                'checksum' => 'Checksum (SHA-256)',
                'source' => 'Recorded by',
                'started_at' => 'Started',
                'finished_at' => 'Finished',
                'error_code' => 'Error code',
            ],
            'options' => [
                'kind' => ['base' => 'Full backup', 'wal' => 'Log (WAL) archive', 'files' => 'File copy'],
                'status' => ['running' => 'Running', 'ok' => 'OK', 'failed' => 'Failed'],
                'source' => ['hosting' => 'Hosting report', 'command' => 'Server command', 'manual' => 'Entered by hand'],
            ],
            'help' => [
                'backup_label' => 'The name the backup tool reports, for example base-2027-01-03-0200.',
                'location_label' => 'A name only, for example "primary storage". Never an address, password or key.',
                'checksum' => 'SHA-256 of the backup file, 64 characters.',
            ],
        ],
    ],

    'examples' => [
        ['kind' => 'base', 'status' => 'ok', 'backup_label' => 'base-2027-01-03-0200', 'location_label' => 'প্রধান স্টোরেজ', 'size_bytes' => 5368709, 'checksum' => str_repeat('a1', 32), 'source' => 'hosting', 'started_at' => '2027-01-03 02:00:00', 'finished_at' => '2027-01-03 02:14:09', 'error_code' => null],
        ['kind' => 'wal', 'status' => 'failed', 'backup_label' => 'wal-000000010000002A', 'location_label' => 'প্রধান স্টোরেজ', 'size_bytes' => 16777216, 'checksum' => null, 'source' => 'hosting', 'started_at' => '2027-01-03 10:00:00', 'finished_at' => '2027-01-03 10:00:05', 'error_code' => 'archive_failed'],
    ],
];
