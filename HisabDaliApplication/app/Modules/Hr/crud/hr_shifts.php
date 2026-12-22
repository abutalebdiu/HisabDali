<?php

// M79.02 Working hours (শিফট) of one business: a name, from, to and the
// minutes somebody may come late. "To" before "from" is a night shift that
// ends the next morning. Generated with: php artisan hisab:crud hr_shifts.
// Hand-added after generating (keep when regenerating): times as 09:00 with
// Bangla digits, one main shift, no delete of a shift somebody has or that
// stands in the attendance, the permission hr.attendance.manage. Batch 18.

return [
    'model' => 'HrShift',
    'table' => 'hr_shifts',
    'route' => 'hr_shifts',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M79.02',
    'permission' => 'hr.attendance',
    'menu' => false,
    'order_by' => ['starts_at' => 'asc', 'name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 60, 'required' => true, 'unique' => true, 'searchable' => true],
        'starts_at' => ['type' => 'text', 'max' => 5, 'required' => true],
        'ends_at' => ['type' => 'text', 'max' => 5, 'required' => true, 'help' => true],
        'grace_minutes' => ['type' => 'integer', 'min' => 0, 'max' => 180, 'required' => true, 'default' => 10, 'help' => true],
        'is_default' => ['type' => 'boolean', 'default' => false, 'help' => true],
        'active' => ['type' => 'boolean', 'default' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কাজের সময় ও শিফট',
            'singular' => 'শিফট',
            'fields' => ['name' => 'নাম', 'starts_at' => 'কয়টা থেকে', 'ends_at' => 'কয়টা পর্যন্ত', 'grace_minutes' => 'কত মিনিট ছাড়', 'is_default' => 'মূল শিফট', 'active' => 'চালু'],
            'help' => [
                'ends_at' => 'শুরুর আগের সময় দিলে রাতের শিফট, পরদিন সকালে শেষ।',
                'grace_minutes' => 'এত মিনিট পরে এলেও দেরি ধরা হবে না।',
                'is_default' => 'যাঁর আলাদা শিফট ঠিক করা নেই, তাঁর জন্য এটা।',
            ],
        ],
        'en' => [
            'title' => 'Working hours and shifts',
            'singular' => 'Shift',
            'fields' => ['name' => 'Name', 'starts_at' => 'From', 'ends_at' => 'Until', 'grace_minutes' => 'Minutes allowed', 'is_default' => 'Main shift', 'active' => 'On'],
            'help' => [
                'ends_at' => 'A time before the start is a night shift that ends the next morning.',
                'grace_minutes' => 'Coming this many minutes after the start is not late.',
                'is_default' => 'For everybody who has no shift of their own.',
            ],
        ],
    ],

    'examples' => [
        ['name' => 'দিনের শিফট', 'starts_at' => '09:00', 'ends_at' => '17:00', 'grace_minutes' => 10, 'is_default' => true, 'active' => true],
        ['name' => 'রাতের শিফট', 'starts_at' => '22:00', 'ends_at' => '06:00', 'grace_minutes' => 15, 'is_default' => false, 'active' => true],
    ],
];
