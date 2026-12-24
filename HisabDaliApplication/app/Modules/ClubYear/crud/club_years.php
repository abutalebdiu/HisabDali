<?php

// M51.05 The annual report of a club, NGO or trust (club_years): the words the committee writes beside the figures of the books. Pages /panel/club_year.
// Generated with: php artisan hisab:crud club_years. Changed by hand after that (batch 32; keep when regenerating): one row for a year of the books, made
// when its words are first saved (so no list of rows, no add and no delete: the list is that of the years); Support\YearReports is the only writer; draft and
// final, the frozen figures, the decisions to show and whether givers are named; the routes stand under club_year with the first day of the year.

return [
    'model' => 'ClubYear',
    'table' => 'club_years',
    'route' => 'club_years',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M51.05',
    'permission' => 'community.club.report',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'starts_on' => ['type' => 'date', 'required' => true],
        'registration' => ['type' => 'text', 'max' => 200, 'searchable' => true, 'list' => false, 'help' => true],
        'did' => ['type' => 'longtext', 'max' => 5000, 'list' => false, 'help' => true],
        'plans' => ['type' => 'longtext', 'max' => 3000, 'list' => false],
        'thanks' => ['type' => 'longtext', 'max' => 2000, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বার্ষিক প্রতিবেদন', 'singular' => 'বার্ষিক প্রতিবেদন',
            'fields' => ['starts_on' => 'বছরের শুরু', 'registration' => 'নিবন্ধনের কথা (চাইলে)', 'did' => 'এ বছর কী কী করা হলো', 'plans' => 'আগামী বছরের পরিকল্পনা', 'thanks' => 'যাঁদের ধন্যবাদ'],
            'help' => ['registration' => 'যেভাবে কাগজে ছাপতে চান, সেভাবে লিখুন। না লিখলে কিছু ছাপা হবে না।', 'did' => 'বড় কাজগুলো কয়েক লাইনে লিখুন। টাকার হিসাব নিজে থেকেই আসবে।'],
        ],
        'en' => [
            'title' => 'Annual report', 'singular' => 'Annual report',
            'fields' => ['starts_on' => 'First day of the year', 'registration' => 'About the registration (if you wish)', 'did' => 'What was done this year', 'plans' => 'Plans for next year', 'thanks' => 'Thanks to'],
            'help' => ['registration' => 'Write it as it should be printed. Left empty, nothing is printed.', 'did' => 'Tell the big things in a few lines. The figures come by themselves.'],
        ],
    ],

    'examples' => [
        ['starts_on' => '2025-07-01', 'did' => 'শীতবস্ত্র বিতরণ', 'plans' => 'পাঠাগার বড় করা'],
        ['starts_on' => '2024-07-01', 'did' => 'পাঠাগার চালু', 'plans' => 'শীতবস্ত্র বিতরণ'],
    ],
];
