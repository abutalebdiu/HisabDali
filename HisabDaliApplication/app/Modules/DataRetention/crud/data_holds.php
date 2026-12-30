<?php

// M26.06 (batch 49) Holds "আটকে রাখা": data of a business, a person or a whole class that no nightly job may delete.
// Generated with "php artisan hisab:crud data_holds", then hand-edited (keep when regenerating): whose data is looked up
// by mobile or name, set once; never deleted, only let go with a reason; URL /admin/data-retention/holds; the
// permission is that of the super admin (admin.settings.update) for looking too.

return [
    'model' => 'RetentionHold',
    'table' => 'retention_holds',
    'route' => 'data_holds',
    'area' => 'admin',
    'module' => 'M26.06',
    'permission' => 'admin.settings',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'subject_type' => ['type' => 'select', 'required' => true, 'options' => ['business', 'user', 'class'], 'editable' => false],
        'subject_name' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true, 'editable' => false],
        'reason' => ['type' => 'longtext', 'max' => 500, 'required' => true, 'help' => true],
        'from_on' => ['type' => 'plan_date', 'required' => true],
        'until_on' => ['type' => 'plan_date', 'required' => true, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'আটকে রাখা ডাটা',
            'singular' => 'আটকে রাখা',
            'fields' => ['subject_type' => 'কার ডাটা', 'subject_name' => 'নাম', 'reason' => 'কারণ', 'from_on' => 'কবে থেকে', 'until_on' => 'আবার দেখার তারিখ'],
            'options' => ['subject_type' => ['business' => 'একটা ব্যবসা', 'user' => 'একজন মানুষ', 'class' => 'ডাটার একটা শ্রেণি']],
            'help' => ['reason' => 'কে বা কোন চিঠিতে রাখতে বলেছে, ১০ থেকে ৫০০ অক্ষরে।', 'until_on' => 'এই দিন পার হলেও নিজে থেকে খোলে না; দেখে নিজের হাতে তুলতে হয়।'],
        ],
        'en' => [
            'title' => 'Data on hold',
            'singular' => 'Hold',
            'fields' => ['subject_type' => 'Whose data', 'subject_name' => 'Name', 'reason' => 'Reason', 'from_on' => 'From', 'until_on' => 'Look again on'],
            'options' => ['subject_type' => ['business' => 'One business', 'user' => 'One person', 'class' => 'One class of data']],
            'help' => ['reason' => 'Who or which letter asked to keep it, 10 to 500 characters.', 'until_on' => 'It does not end by itself after this day; somebody looks and lets it go by hand.'],
        ],
    ],

    'examples' => [
        ['subject_type' => 'class', 'subject_name' => 'Messages', 'reason' => 'থানার চিঠি ১২/২০২৬', 'from_on' => '2026-12-30', 'until_on' => '2027-03-01'],
        ['subject_type' => 'class', 'subject_name' => 'OTP', 'reason' => 'আদালতের চিঠি ৩/২০২৭', 'from_on' => '2026-12-30', 'until_on' => '2027-03-10'],
    ],
];
