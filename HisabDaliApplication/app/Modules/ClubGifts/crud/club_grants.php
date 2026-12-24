<?php

// M51.02 Grants with terms (club_grants): what a donor has agreed to give a club, NGO or trust, and for what. Pages /panel/club_gifts/grants.
// Generated with: php artisan hisab:crud club_grants. Changed by hand after that (batch 31; keep when regenerating): Support\Grants is the
// only writer; donor and project are picked from their lists, the parts (day and sum) are lines of the form, the number (AN-1) and the state
// are set by the software, what came and what was spent is read from the ledger, the page of one grant, its routes stand under club_gifts.

return [
    'model' => 'ClubGrant',
    'table' => 'club_grants',
    'route' => 'club_grants',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M51.02',
    'permission' => 'community.club.gift',
    'menu' => false,
    'order_by' => ['agreed_on' => 'desc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 120, 'required' => true, 'searchable' => true, 'help' => true],
        'agreed_on' => ['type' => 'date', 'required' => true],
        'promised' => ['type' => 'money', 'required' => true],
        'purpose' => ['type' => 'longtext', 'max' => 500, 'required' => true, 'list' => false, 'help' => true],
        'from_on' => ['type' => 'date'],
        'until_on' => ['type' => 'date'],
        'report_on' => ['type' => 'date', 'help' => true],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'অনুদানের শর্ত', 'singular' => 'অনুদান',
            'fields' => ['name' => 'কাগজের নাম বা নম্বর', 'agreed_on' => 'কবে ঠিক হয়েছে', 'promised' => 'কত টাকা দেওয়ার কথা', 'purpose' => 'কী কাজের জন্য', 'from_on' => 'কাজ শুরু', 'until_on' => 'কাজ শেষ', 'report_on' => 'দাতাকে প্রতিবেদন কবে দিতে হবে', 'note' => 'আর কিছু লেখার থাকলে'],
            'help' => ['name' => 'যেমন: শীতবস্ত্র ২০২৬, বা চিঠির নম্বর', 'purpose' => 'দাতা যে কাজের জন্য দিচ্ছেন, নিজের কথায়।', 'report_on' => 'ঠিক করা না থাকলে খালি রাখুন।'],
        ],
        'en' => [
            'title' => 'Terms of grants', 'singular' => 'Grant',
            'fields' => ['name' => 'Name or number of the paper', 'agreed_on' => 'Agreed on', 'promised' => 'Sum promised', 'purpose' => 'What it is for', 'from_on' => 'Work begins', 'until_on' => 'Work ends', 'report_on' => 'Report to the donor due on', 'note' => 'Anything else'],
            'help' => ['name' => 'For example: Winter clothes 2026, or the number of a letter', 'purpose' => 'The work the donor gives it for, in your own words.', 'report_on' => 'Leave it empty when nothing was set.'],
        ],
    ],

    'examples' => [
        ['name' => 'শীতবস্ত্র ২০২৬', 'agreed_on' => '2026-11-10', 'promised' => 100000, 'purpose' => 'শীতের কম্বল দেওয়া'],
        ['name' => 'পাঠাগারের বই', 'agreed_on' => '2026-12-01', 'promised' => 50000, 'purpose' => 'পাঠাগারের জন্য বই কেনা'],
    ],
];
