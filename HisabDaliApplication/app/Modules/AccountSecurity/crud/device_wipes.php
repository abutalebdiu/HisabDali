<?php

// M25.06 Device protection, lock and wipe (SRS R1 Part 3a M25.06; Part 1 §5.3
// user_devices.wipe_business_ids). One row per order to remove one business's
// data from one phone: the owner cut a staff member's phone off ("এই ফোন থেকে
// ব্যবসার তথ্য মুছুন"), the member was removed (M02.03), or the business closed.
// The phone learns of it at its next device check, sends its unsent entries
// first, deletes the business's database and key, then reports wipe-done.
// Generated with: php artisan hisab:crud device_wipes. Hand-added after
// generating (keep when regenerating): no add/edit form (rows are made by
// Support/DeviceProtection), the page lists the business's staff phones
// (user_devices of active members) with their open wipe orders, an owner
// order also blocks the phone from the business until lifted, status
// pending → done (phone reported) or lifted (owner undid it before or after).

return [
    'model' => 'DeviceBusinessWipe',
    'table' => 'device_business_wipes',
    'route' => 'staff_devices',
    'area' => 'panel',
    'module' => 'M25.06',
    'permission' => 'core.business.member',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'reason' => ['type' => 'select', 'required' => true, 'options' => ['owner', 'member_removed', 'business_closed'], 'default' => 'owner'],
        'note' => ['type' => 'longtext', 'max' => 200, 'searchable' => true, 'help' => true],
        'status' => ['type' => 'select', 'required' => true, 'options' => ['pending', 'done', 'lifted'], 'default' => 'pending'],
        'unsent_rejected' => ['type' => 'integer', 'min' => 0, 'max' => 100000, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কর্মীদের ফোন',
            'singular' => 'ফোন থেকে মোছা',
            'fields' => [
                'reason' => 'কেন',
                'note' => 'কারণ লিখুন',
                'status' => 'অবস্থা',
                'unsent_rejected' => 'যে এন্ট্রি নেওয়া যায়নি',
            ],
            'options' => [
                'reason' => ['owner' => 'মালিক বন্ধ করেছেন', 'member_removed' => 'কর্মী বাদ দেওয়া হয়েছে', 'business_closed' => 'ব্যবসা বন্ধ'],
                'status' => ['pending' => 'ফোনের অপেক্ষায়', 'done' => 'মোছা হয়েছে', 'lifted' => 'তুলে নেওয়া হয়েছে'],
            ],
            'help' => [
                'note' => 'যেমন: ফোন হারিয়ে গেছে। কর্মী এটা দেখতে পাবেন।',
            ],
        ],
        'en' => [
            'title' => 'Staff phones',
            'singular' => 'Phone wipe',
            'fields' => [
                'reason' => 'Why',
                'note' => 'Reason',
                'status' => 'Status',
                'unsent_rejected' => 'Entries not accepted',
            ],
            'options' => [
                'reason' => ['owner' => 'Owner cut it off', 'member_removed' => 'Member removed', 'business_closed' => 'Business closed'],
                'status' => ['pending' => 'Waiting for the phone', 'done' => 'Wiped', 'lifted' => 'Lifted'],
            ],
            'help' => [
                'note' => 'For example: the phone was lost. The staff member can see this.',
            ],
        ],
    ],

    'examples' => [
        ['reason' => 'owner', 'note' => 'ফোন হারিয়ে গেছে', 'status' => 'pending', 'unsent_rejected' => null],
        ['reason' => 'member_removed', 'note' => null, 'status' => 'done', 'unsent_rejected' => 2],
    ],
];
