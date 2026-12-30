<?php

// M41.01-03 Operations, shared texts: statuses and messages (SRS R1 Part 3a MSG-M41.01..03). Written by hand.
return [
    'status' => [
        'planned' => 'পরিকল্পনা',
        'active' => 'চলছে',
        'harvesting' => 'ফসল তোলা চলছে',
        'returned' => 'গাড়ি ফেরত এসেছে',
        'completed' => 'শেষ',
        'abandoned' => 'বাদ',
        'cancelled' => 'বাতিল',
        'closed' => 'বন্ধ',
        // Batch 28 (M45.01).
        'contract_project' => ['planned' => 'শুরু হয়নি', 'active' => 'চলছে', 'paused' => 'থেমে আছে', 'completed' => 'হস্তান্তর হয়েছে', 'closed' => 'শেষ', 'cancelled' => 'বাতিল'],
        // Batch 29 (M47.01).
        'freelance_project' => ['planned' => 'কথা চলছে', 'active' => 'চলছে', 'paused' => 'থেমে আছে', 'completed' => 'হস্তান্তর হয়েছে', 'cancelled' => 'বাতিল'],
        'mosque_project' => ['planned' => 'পরিকল্পনা', 'active' => 'চলছে', 'paused' => 'থেমে আছে', 'completed' => 'শেষ হয়েছে', 'cancelled' => 'বাতিল'],
        'building_work' => ['planned' => 'পরিকল্পনা', 'active' => 'চলছে', 'paused' => 'থেমে আছে', 'completed' => 'শেষ হয়েছে', 'cancelled' => 'বাতিল'],
        'club_program' => ['planned' => 'পরিকল্পনা', 'active' => 'চলছে', 'paused' => 'থেমে আছে', 'completed' => 'শেষ হয়েছে', 'cancelled' => 'বাতিল'],
        'home_saving' => ['active' => 'চলছে', 'completed' => 'শেষ হয়েছে', 'cancelled' => 'বাদ'],
        'crop_cycle' => [
            'planned' => 'পরিকল্পনা',
            'active' => 'চলছে',
            'harvesting' => 'ফসল তোলা চলছে',
            'completed' => 'শেষ',
            'abandoned' => 'বাদ',
        ],
    ],
    'moves' => [
        'active' => 'চালু করুন',
        'harvesting' => 'ফসল তোলা শুরু',
        'completed' => 'শেষ করুন',
        'abandoned' => 'বাদ দিন',
        'cancelled' => 'বাতিল করুন',
        'reopen' => 'আবার চালু করুন',
    ],
    'msg' => [
        'saved' => '":name" (:code) সংরক্ষিত হয়েছে',
        'status_changed' => '":name" এখন :status',
        'transition_not_allowed' => '":from" থেকে ":to" করা যায় না',
        'delete_blocked' => 'এর সাথে :nটি এন্ট্রি আছে, তাই মোছা যাবে না। দরকার হলে "বাদ" করুন।',
        'closed' => '":name" শেষ বা বাদ হয়েছে; নতুন এন্ট্রি দিতে আগে আবার চালু করুন',
        'closed_flag' => 'শেষ হওয়া ":name"-এর পরে আসা এন্ট্রি; খরচ চক্রের খরচেই থাকবে',
        'reopen_confirm' => '":name" আবার চালু করলে শেষের খরচ-সমন্বয় বাতিল হবে। কারণ লিখুন।',
        'abandon_confirm' => '":name" বাদ দিলে এর খরচ ক্ষতি হিসেবে থাকবে আর বাকি কাজের তালিকা বন্ধ হবে। কারণ লিখুন।',
        'reason_needed' => 'কারণ লিখুন (:min থেকে :max অক্ষর)',
        'future_date' => 'আজকের পরের তারিখ দেওয়া যায় না',
        'end_before_start' => 'শেষের তারিখ শুরুর তারিখের (:date) আগে হতে পারে না',
        'deleted' => 'মুছে ফেলা হয়েছে',
        'occurrence_not_open' => 'এই কাজটি আর খোলা নেই; অন্য কাজ বেছে নিন',
        'activity_cancelled' => 'বাতিল হওয়া কাজ বদলানো যায় না',
        'plot_must_match' => 'এই কাজ চক্রের জমিতেই লেখা যায়; শুধু বীজতলা অন্য জমিতে হতে পারে',
        'no_accounts' => 'খরচ লেখার খাত বা টাকার হিসাব পাওয়া যায়নি; হিসাবের খাত দেখুন',
        'edit_reverse_reason' => 'কাজের এন্ট্রি বদলানোয় আগের হিসাব ফেরত',
        'not_allowed' => 'এটি করার অনুমতি আপনার নেই',
    ],

    // Batch 51: a project of somebody else, for who sees only the own ones.
    'not_yours' => 'আরেক জনের কাজ বা সাইট',
];
