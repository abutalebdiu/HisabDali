<?php

// M25.07 App version check, local database upgrade and force update (SRS R1
// Part 2b M25.07, admin page PG-D17). The list of app releases per platform
// (android, ios, web): version name, build (version code), the local
// database schema version the build uses, force update, release notes and
// date. The thresholds the app is checked against (minimum to send entries,
// minimum supported, latest) are one row per platform in app_versions
// (Models/AppVersion, edited on its own form with a reason).
// Generated with the hisab:crud generator (artisan was not available where
// it was built: php /tmp/w/gen.php), then hand-edited (keep when
// regenerating): no delete (a release is withdrawn), the platform and build
// are set once, a reason on every save (FR-M25.07-10, audited), a live
// release raises "latest" and a force-update release raises "minimum
// supported" on its platform, the per-platform threshold cards and form,
// the JSON check (Support/VersionCheck, Controllers/AppVersionCheckController).

return [
    'model' => 'AppRelease',
    'table' => 'app_releases',
    'route' => 'app_versions',
    'area' => 'admin',
    'module' => 'M25.07',
    'permission' => 'admin.settings',
    'menu' => false,
    'order_by' => ['platform' => 'asc', 'build' => 'desc'],

    'fields' => [
        'platform' => ['type' => 'select', 'required' => true, 'options' => ['android', 'ios', 'web'], 'default' => 'android', 'editable' => false],
        // Shown to people, for example 1.4.2.
        'version_name' => ['type' => 'text', 'max' => 20, 'required' => true, 'searchable' => true, 'help' => true],
        // The version code the app sends in X-App-Build; unique per platform.
        'build' => ['type' => 'integer', 'min' => 1, 'max' => 1000000, 'required' => true, 'editable' => false, 'help' => true],
        // Schema version of the phone's local database in this build (M25.01, FR-M25.07-05).
        'local_schema_version' => ['type' => 'integer', 'min' => 1, 'max' => 10000, 'required' => true, 'default' => 1, 'help' => true],
        'force_update' => ['type' => 'boolean', 'help' => true],
        'released_on' => ['type' => 'plan_date', 'required' => true],
        'notes_bn' => ['type' => 'longtext', 'max' => 1000, 'required' => true, 'searchable' => true, 'list' => false],
        'notes_en' => ['type' => 'longtext', 'max' => 1000, 'list' => false, 'help' => true],
        'status' => ['type' => 'select', 'required' => true, 'options' => ['draft', 'live', 'withdrawn'], 'default' => 'draft', 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'অ্যাপের সংস্করণ',
            'singular' => 'সংস্করণ',
            'fields' => [
                'platform' => 'প্ল্যাটফর্ম',
                'version_name' => 'সংস্করণের নাম',
                'build' => 'বিল্ড নম্বর',
                'local_schema_version' => 'ফোনের ডাটাবেসের সংস্করণ',
                'force_update' => 'আপডেট বাধ্যতামূলক',
                'released_on' => 'প্রকাশের তারিখ',
                'notes_bn' => 'কী নতুন (বাংলা)',
                'notes_en' => 'কী নতুন (ইংরেজি)',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'platform' => ['android' => 'Android', 'ios' => 'iPhone (iOS)', 'web' => 'ওয়েব'],
                'status' => ['draft' => 'খসড়া', 'live' => 'চালু', 'withdrawn' => 'তুলে নেওয়া'],
            ],
            'help' => [
                'version_name' => 'মানুষ যে নাম দেখে, যেমন 1.4.2।',
                'build' => 'অ্যাপ প্রতিটি অনুরোধে যে নম্বর পাঠায় (version code)। একই প্ল্যাটফর্মে দুবার হবে না, পরে বদলানো যাবে না।',
                'local_schema_version' => 'এই বিল্ডে ফোনের ভেতরের ডাটাবেস কোন সংস্করণে থাকে। ডাটাবেস বদলালে এক বাড়ান।',
                'force_update' => 'টিক দিলে চালু করার সাথে সাথে এর আগের সব বিল্ডকে আপডেট করতে হবে। অফলাইনের এন্ট্রি হারাবে না।',
                'notes_en' => 'খালি রাখলে ইংরেজিতেও বাংলা লেখাটাই দেখাবে।',
                'status' => 'খসড়া: কেউ দেখে না। চালু: অ্যাপ এটাকে সর্বশেষ ধরে। তুলে নেওয়া: আর দেখানো হয় না।',
            ],
        ],
        'en' => [
            'title' => 'App versions',
            'singular' => 'Version',
            'fields' => [
                'platform' => 'Platform',
                'version_name' => 'Version name',
                'build' => 'Build number',
                'local_schema_version' => 'Phone database version',
                'force_update' => 'Force update',
                'released_on' => 'Release date',
                'notes_bn' => "What's new (Bangla)",
                'notes_en' => "What's new (English)",
                'status' => 'Status',
            ],
            'options' => [
                'platform' => ['android' => 'Android', 'ios' => 'iPhone (iOS)', 'web' => 'Web'],
                'status' => ['draft' => 'Draft', 'live' => 'Live', 'withdrawn' => 'Withdrawn'],
            ],
            'help' => [
                'version_name' => 'The name people see, for example 1.4.2.',
                'build' => 'The number the app sends with every request (version code). Unique per platform; cannot be changed later.',
                'local_schema_version' => "The version of the phone's own database in this build. Raise it by one when the database changes.",
                'force_update' => 'When ticked, every older build must update as soon as this one is live. Offline entries are not lost.',
                'notes_en' => 'Leave empty to show the Bangla text in English too.',
                'status' => 'Draft: nobody sees it. Live: the app treats it as the latest. Withdrawn: no longer shown.',
            ],
        ],
    ],

    'examples' => [
        ['platform' => 'android', 'version_name' => '1.0.4', 'build' => 104, 'local_schema_version' => 2, 'force_update' => false, 'released_on' => '2026-12-10', 'notes_bn' => 'খরচের খাতায় ছোট ভুল ঠিক করা হয়েছে।', 'status' => 'live'],
        ['platform' => 'web', 'version_name' => '1.0.1', 'build' => 2, 'local_schema_version' => 1, 'force_update' => false, 'released_on' => '2026-12-11', 'notes_bn' => 'ওয়েব প্যানেলে দ্রুত লোড হয়।', 'status' => 'draft'],
    ],
];
