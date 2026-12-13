<?php

// M22.02 Push and in-app notification (SRS R1 Part 3a M22.02; M22.03 for the
// preferences). The person's own inbox in the business panel: every in-app
// notification of every business they belong to, newest first, with the
// read state, "সব পড়া হয়েছে ধরুন" and the bell count in the header (PG-A65,
// web twin). Rows are written only by App\Modules\Notifications\Support\Notify
// (one in-app row and at most one push row per person and event); nobody
// adds or edits one on a form.
// Generated with the hisab:crud generator (artisan was not available where it
// was built: php /tmp/w/gen.php), then hand-edited (keep when regenerating):
// no add, edit or delete pages; not scoped to the open business (the inbox
// covers all the person's businesses); push rows, dedupe_key, quiet hours and
// the daily limit; the preferences page (M22.03) and the JSON twins of the
// app's /me/notifications endpoints.

return [
    'model' => 'Notification',
    'table' => 'notifications',
    'route' => 'notifications',
    'area' => 'panel',
    'module' => 'M22.02',
    'menu' => false,
    'per_page' => 30,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'type' => ['type' => 'code', 'max' => 80, 'required' => true],
        'group_key' => ['type' => 'select', 'required' => true, 'options' => ['reminders', 'stock', 'team', 'system', 'security'], 'default' => 'system'],
        'channel' => ['type' => 'select', 'required' => true, 'options' => ['in_app', 'push'], 'default' => 'in_app'],
        'title' => ['type' => 'text', 'max' => 120, 'searchable' => true],
        'body' => ['type' => 'longtext', 'max' => 2000, 'required' => true, 'searchable' => true, 'list' => false],
        'url' => ['type' => 'text', 'max' => 500, 'list' => false],
        'status' => ['type' => 'select', 'required' => true, 'options' => ['queued', 'sent', 'delivered', 'read', 'failed', 'cancelled', 'skipped'], 'default' => 'sent', 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'নোটিফিকেশন',
            'singular' => 'নোটিফিকেশন',
            'fields' => [
                'type' => 'ধরন',
                'group_key' => 'দল',
                'channel' => 'মাধ্যম',
                'title' => 'শিরোনাম',
                'body' => 'লেখা',
                'url' => 'কোথায় খুলবে',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'group_key' => ['reminders' => 'মনে করানো', 'stock' => 'মজুদ', 'team' => 'কর্মী', 'system' => 'হিসাবডালি', 'security' => 'নিরাপত্তা'],
                'channel' => ['in_app' => 'অ্যাপের ভেতরে', 'push' => 'ফোনে'],
                'status' => ['queued' => 'পাঠানোর অপেক্ষায়', 'sent' => 'পাঠানো হয়েছে', 'delivered' => 'পৌঁছেছে', 'read' => 'পড়া হয়েছে', 'failed' => 'যায়নি', 'cancelled' => 'বাতিল', 'skipped' => 'পাঠানো হয়নি'],
            ],
        ],
        'en' => [
            'title' => 'Notifications',
            'singular' => 'Notification',
            'fields' => [
                'type' => 'Type',
                'group_key' => 'Group',
                'channel' => 'Channel',
                'title' => 'Title',
                'body' => 'Text',
                'url' => 'Opens',
                'status' => 'Status',
            ],
            'options' => [
                'group_key' => ['reminders' => 'Reminders', 'stock' => 'Stock', 'team' => 'Team', 'system' => 'HisabDali', 'security' => 'Security'],
                'channel' => ['in_app' => 'In the app', 'push' => 'Phone'],
                'status' => ['queued' => 'Waiting to send', 'sent' => 'Sent', 'delivered' => 'Delivered', 'read' => 'Read', 'failed' => 'Not sent', 'cancelled' => 'Cancelled', 'skipped' => 'Held back'],
            ],
        ],
    ],

    // Sample rows for the generated test (BR-M22.03-04 samples).
    'examples' => [
        ['type' => 'stock.shortage', 'group_key' => 'stock', 'channel' => 'in_app', 'title' => 'মজুদ কম পড়েছে', 'body' => '"ইউরিয়া সার" হিসাবের চেয়ে ২ বস্তা কম। গুনে মিলিয়ে নিন।', 'url' => '/panel/stock'],
        ['type' => 'reminder.payment_due', 'group_key' => 'reminders', 'channel' => 'in_app', 'title' => 'টাকা দেওয়ার দিন', 'body' => 'করিম ট্রেডার্স-কে ৳১২,৫০০.০০ (দোকান ভাড়া)', 'url' => null],
    ],
];
