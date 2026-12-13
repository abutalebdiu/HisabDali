<?php

// M01.03 Profile and address, M01.04 Multi-role and role switch (SRS R1
// Part 2a M01.03, M01.04). On the website's account area ("আমার প্রোফাইল"
// at /account/profile, "আমার ব্যবসা" at /account/businesses), because a
// person may have no business yet.
// The table here is user_photos: the profile photo, a stand-in for the
// attachments table of M34 with owner type "user" (§3.0.16 is not built).
// Generated with: php artisan hisab:crud profile. Hand-added after
// generating (keep when regenerating): no list/add/edit pages for photos;
// the profile form edits users (name, locale, location, address_line,
// photo_attachment_id); one photo is "active", the one before it becomes
// "replaced" and its file is removed after config profile.photo_keep_days
// (FR-M01.03-04); a photo never used is removed after
// profile.unused_photo_hours; the multi-role pages read memberships only.

return [
    'model' => 'UserPhoto',
    'table' => 'user_photos',
    'route' => 'profile',
    'area' => 'panel',
    'menu' => false,
    'module' => 'M01.03',
    'per_page' => 25,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'original_name' => ['type' => 'text', 'max' => 200, 'searchable' => true],
        'mime' => ['type' => 'select', 'options' => ['image_jpeg', 'image_png', 'image_webp'], 'required' => true],
        'size_bytes' => ['type' => 'integer', 'min' => 1, 'max' => 2147483647, 'required' => true],
        'status' => ['type' => 'select', 'options' => ['pending', 'active', 'replaced', 'removed'], 'required' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'আমার প্রোফাইল',
            'singular' => 'ছবি',
            'fields' => [
                'original_name' => 'ফাইলের নাম',
                'mime' => 'ধরন',
                'size_bytes' => 'আকার',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'mime' => ['image_jpeg' => 'JPEG', 'image_png' => 'PNG', 'image_webp' => 'WebP'],
                'status' => ['pending' => 'আপলোড হয়েছে', 'active' => 'চালু', 'replaced' => 'বদলানো', 'removed' => 'সরানো'],
            ],
            'help' => [],
        ],
        'en' => [
            'title' => 'My profile',
            'singular' => 'Photo',
            'fields' => [
                'original_name' => 'File name',
                'mime' => 'Kind',
                'size_bytes' => 'Size',
                'status' => 'Status',
            ],
            'options' => [
                'mime' => ['image_jpeg' => 'JPEG', 'image_png' => 'PNG', 'image_webp' => 'WebP'],
                'status' => ['pending' => 'Uploaded', 'active' => 'In use', 'replaced' => 'Replaced', 'removed' => 'Removed'],
            ],
            'help' => [],
        ],
    ],

    'examples' => [
        ['original_name' => 'rahim.jpg', 'mime' => 'image_jpeg', 'size_bytes' => 182400, 'status' => 'active'],
        ['original_name' => 'purono.png', 'mime' => 'image_png', 'size_bytes' => 240000, 'status' => 'replaced'],
    ],
];
