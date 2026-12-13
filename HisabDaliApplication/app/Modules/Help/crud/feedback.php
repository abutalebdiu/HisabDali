<?php

// M01.07 Feedback inbox (SRS R1 Part 5a M01.07, admin page PG-D16 tab
// "Feedback"; Part 1 §5.3 "feedback" with the Part 5a additions). Users send
// a problem, an idea or a question from the panel or the app; support reads,
// replies and closes. Article votes ("এই লেখা কি কাজে লেগেছে?") are rows of
// the same table with category article_vote and no status.
// Generated with the hisab:crud generator (php /tmp/w/gen.php), then
// hand-edited (keep when regenerating): no add or delete from the admin
// side; the list has filters instead of a plain search; the detail page
// shows the masked number and the diagnostics, sets new → seen, and has the
// reply and status forms with the version check (FR-ID-05).

return [
    'model' => 'Feedback',
    'table' => 'feedback',
    'route' => 'feedback',
    'area' => 'admin',
    'module' => 'M01.07',
    'permission' => 'admin.user',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'category' => ['type' => 'select', 'required' => true, 'options' => ['bug', 'idea', 'question', 'article_vote']],
        'message' => ['type' => 'longtext', 'max' => 1000, 'searchable' => true],
        'rating' => ['type' => 'integer', 'min' => 1, 'max' => 5],
        'screen_key' => ['type' => 'code', 'max' => 60],
        'app_build' => ['type' => 'integer', 'min' => 1, 'max' => 999999],
        'status' => ['type' => 'select', 'options' => ['new', 'seen', 'answered', 'closed'], 'form' => false],
        'reply_text' => ['type' => 'longtext', 'max' => 1000, 'list' => false],
        'internal_note' => ['type' => 'longtext', 'max' => 1000, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'মতামত',
            'singular' => 'মতামত',
            'fields' => [
                'category' => 'কী জানাতে চান',
                'message' => 'আপনার কথা',
                'rating' => 'অ্যাপটি কেমন লাগছে',
                'screen_key' => 'পাতা',
                'app_build' => 'app build',
                'status' => 'অবস্থা',
                'reply_text' => 'উত্তর',
                'internal_note' => 'ভেতরের নোট',
            ],
            'options' => [
                'category' => ['bug' => 'সমস্যা', 'idea' => 'পরামর্শ', 'question' => 'প্রশ্ন', 'article_vote' => 'লেখার ভোট'],
                'status' => ['new' => 'নতুন', 'seen' => 'দেখা হয়েছে', 'answered' => 'উত্তর দেওয়া', 'closed' => 'বন্ধ'],
            ],
            'help' => [],
        ],
        'en' => [
            'title' => 'Feedback',
            'singular' => 'Feedback',
            'fields' => [
                'category' => 'What is it about',
                'message' => 'Your message',
                'rating' => 'How do you like the app',
                'screen_key' => 'Page',
                'app_build' => 'App build',
                'status' => 'Status',
                'reply_text' => 'Reply',
                'internal_note' => 'Internal note',
            ],
            'options' => [
                'category' => ['bug' => 'Problem', 'idea' => 'Idea', 'question' => 'Question', 'article_vote' => 'Article vote'],
                'status' => ['new' => 'New', 'seen' => 'Seen', 'answered' => 'Answered', 'closed' => 'Closed'],
            ],
            'help' => [],
        ],
    ],

    'examples' => [
        ['category' => 'bug', 'message' => 'মেমো শেয়ার করতে গেলে আটকে যায়', 'rating' => 3, 'screen_key' => 'PG-A42', 'app_build' => 121, 'status' => 'new', 'reply_text' => null, 'internal_note' => null],
        ['category' => 'idea', 'message' => 'বাকির খাতায় গ্রাম অনুযায়ী ভাগ করে দেখার সুবিধা চাই', 'rating' => 5, 'screen_key' => 'PG-A48', 'app_build' => 121, 'status' => 'new', 'reply_text' => null, 'internal_note' => null],
    ],
];
