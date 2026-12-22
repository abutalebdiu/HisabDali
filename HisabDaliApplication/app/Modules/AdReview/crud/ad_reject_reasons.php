<?php

// M80.07 Why an ad is sent back to be changed or refused (Plan 07 §7): the
// fixed list an admin picks from. The poster reads the name and what to do.
// Generated with: php artisan hisab:crud ad_reject_reasons. Hand-added after
// generating (keep when regenerating): the tabs, a reason that was used is
// switched off and not deleted, only a refusal can start the ladder of the
// same ad again and again, audit.

return [
    'model' => 'AdRejectReason',
    'table' => 'ad_reject_reasons',
    'route' => 'ad_reject_reasons',
    'area' => 'admin',
    'module' => 'M80.07',
    'permission' => 'admin.ad_setup',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'key' => ['type' => 'code', 'max' => 40, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'name_bn' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true, 'list' => false],
        'todo_bn' => ['type' => 'longtext', 'max' => 300, 'required' => true, 'list' => false, 'help' => true],
        'todo_en' => ['type' => 'longtext', 'max' => 300, 'required' => true, 'list' => false],
        'outcome' => ['type' => 'select', 'options' => ['fix', 'reject'], 'default' => 'fix', 'required' => true, 'help' => true],
        'starts_ladder' => ['type' => 'boolean', 'default' => false, 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'default' => 100],
        'is_active' => ['type' => 'boolean', 'default' => true, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বিজ্ঞাপন ফেরত ও বাতিলের কারণ',
            'singular' => 'কারণ',
            'fields' => ['key' => 'কোড', 'name_bn' => 'কারণ (বাংলা)', 'name_en' => 'কারণ (ইংরেজি)', 'todo_bn' => 'কী করতে হবে (বাংলা)', 'todo_en' => 'কী করতে হবে (ইংরেজি)', 'outcome' => 'কী হয়', 'starts_ladder' => 'একই বিজ্ঞাপন বারবার দেওয়ার কারণ', 'sort' => 'ক্রম', 'is_active' => 'চালু'],
            'options' => ['outcome' => ['fix' => 'ঠিক করতে ফেরত যায়', 'reject' => 'বাতিল হয়']],
            'help' => [
                'key' => 'ছোট হাতের ইংরেজি অক্ষর, সংখ্যা আর _ (যেমন wrong_category)। পরে বদলানো যাবে না।',
                'todo_bn' => 'যিনি বিজ্ঞাপন দিয়েছেন তিনি এটা পড়বেন। সহজ করে লিখুন।',
                'outcome' => 'ফেরত গেলে ঠিক করে আবার জমা দেওয়া যায়। বাতিল হলে আর চালু হয় না।',
                'starts_ladder' => 'এই কারণে বাতিল করলে শাস্তির পরের ধাপ শুরু হয়। শুধু "বাতিল হয়" কারণে টিক দেওয়া যায়।',
                'is_active' => 'টিক তুলে দিলে নতুন করে বাছা যাবে না। আগের সিদ্ধান্ত যেমন ছিল থাকবে।',
            ],
        ],
        'en' => [
            'title' => 'Reasons to send back or refuse an ad',
            'singular' => 'Reason',
            'fields' => ['key' => 'Code', 'name_bn' => 'Reason (Bangla)', 'name_en' => 'Reason (English)', 'todo_bn' => 'What to do (Bangla)', 'todo_en' => 'What to do (English)', 'outcome' => 'What happens', 'starts_ladder' => 'It is about the same ad again and again', 'sort' => 'Order', 'is_active' => 'On'],
            'options' => ['outcome' => ['fix' => 'Goes back to be changed', 'reject' => 'Is refused']],
            'help' => [
                'key' => 'Lower-case English letters, digits and _ (for example wrong_category). Cannot be changed later.',
                'todo_bn' => 'The person who posted the ad reads this. Keep it simple.',
                'outcome' => 'An ad that goes back can be changed and sent again. A refused one never goes live.',
                'starts_ladder' => 'Refusing an ad with this reason starts the next step of the penalties. Only for a reason that refuses.',
                'is_active' => 'Off: nobody can pick it any more. Earlier decisions stay as they are.',
            ],
        ],
    ],

    'examples' => [
        ['key' => 'too_dark', 'name_bn' => 'ছবি বেশি অন্ধকার', 'name_en' => 'The photo is too dark', 'todo_bn' => 'দিনের আলোয় আবার ছবি তুলুন।', 'todo_en' => 'Take the photo again in daylight.', 'outcome' => 'fix', 'starts_ladder' => false, 'sort' => 210, 'is_active' => true],
        ['key' => 'test_only', 'name_bn' => 'পরীক্ষার বিজ্ঞাপন', 'name_en' => 'Only a test', 'todo_bn' => 'আসল জিনিসের বিজ্ঞাপন দিন।', 'todo_en' => 'Post an ad for a real thing.', 'outcome' => 'reject', 'starts_ladder' => false, 'sort' => 220, 'is_active' => true],
    ],
];
