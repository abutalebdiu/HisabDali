<?php

// M01.05 Devices and sessions (SRS R1 Part 2a M01.05, PG-A60 → নিরাপত্তা;
// on the website "আমার ডিভাইস" at /account/devices). Every phone and browser
// signed in to a person's account, from user_devices. The person signs out
// one device or every device except this one. Records are never shown to
// anyone else here (admins see them on PG-D04, M24.02).
// Generated with: php artisan hisab:crud devices. Hand-added after
// generating (keep when regenerating): no add, edit or delete; the page lives
// in the website's account area (routes/site/account_security.php), not the
// business panel, because a person may have no business; a row is made at
// sign-in (Support/Devices::recordSignIn, Login event); "এই ফোন" marker;
// sign out ends the browser session in the sessions table; only the IP area
// (first part of the address) is kept, never the full address.

return [
    'model' => 'UserDevice',
    'table' => 'user_devices',
    'route' => 'devices',
    'area' => 'panel',
    'menu' => false,
    'module' => 'M01.05',
    'per_page' => 25,
    'order_by' => ['last_seen_at' => 'desc'],

    'fields' => [
        'model' => ['type' => 'text', 'max' => 60, 'searchable' => true],
        'platform' => ['type' => 'select', 'options' => ['android', 'web'], 'required' => true],
        'device_code' => ['type' => 'code', 'max' => 4, 'unique' => true],
        'os_version' => ['type' => 'text', 'max' => 60, 'list' => false],
        'app_build' => ['type' => 'integer', 'min' => 1, 'max' => 2147483647, 'list' => false],
        'ip_area' => ['type' => 'text', 'max' => 45, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'আমার ডিভাইস',
            'singular' => 'ডিভাইস',
            'fields' => [
                'model' => 'ডিভাইস',
                'platform' => 'ধরন',
                'device_code' => 'ডিভাইস কোড',
                'os_version' => 'সিস্টেম',
                'app_build' => 'অ্যাপ ভার্সন',
                'ip_area' => 'এলাকা (IP)',
            ],
            'options' => [
                'platform' => ['android' => 'অ্যান্ড্রয়েড অ্যাপ', 'web' => 'ব্রাউজার'],
            ],
            'help' => [],
        ],
        'en' => [
            'title' => 'My devices',
            'singular' => 'Device',
            'fields' => [
                'model' => 'Device',
                'platform' => 'Kind',
                'device_code' => 'Device code',
                'os_version' => 'System',
                'app_build' => 'App version',
                'ip_area' => 'Area (IP)',
            ],
            'options' => [
                'platform' => ['android' => 'Android app', 'web' => 'Browser'],
            ],
            'help' => [],
        ],
    ],

    'examples' => [
        ['model' => 'Chrome · Android', 'platform' => 'web', 'device_code' => 'm3xr', 'os_version' => null, 'app_build' => null, 'ip_area' => '103.112.x.x'],
        ['model' => 'Samsung A15', 'platform' => 'android', 'device_code' => 't9kd', 'os_version' => 'Android 14', 'app_build' => 27, 'ip_area' => '27.147.x.x'],
    ],
];
