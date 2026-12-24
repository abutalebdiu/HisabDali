<?php

// M49.06 Meetings of an association, a mosque (M48), a building (M50) and a club (M51). Pages /panel/meetings.
// Generated with: php artisan hisab:crud meetings. Changed by hand after that (batch 31; keep when regenerating): Support\Meetings is the only
// writer; agenda, who came, words on each point, decisions, notice, SMS, approval and papers; permissions and module through CommunityAccess.

return [
    'model' => 'Meeting',
    'table' => 'meetings',
    'route' => 'meetings',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M49.06',
    'permission' => 'community.association.meeting',
    'menu' => false,
    'order_by' => ['day' => 'desc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['general', 'annual', 'special', 'committee', 'other'], 'required' => true, 'default' => 'general'],
        'kind_words' => ['type' => 'text', 'max' => 60, 'list' => false],
        'number' => ['type' => 'integer', 'required' => true, 'help' => true],
        'day' => ['type' => 'plan_date', 'required' => true],
        'place' => ['type' => 'text', 'max' => 150, 'searchable' => true],
        'notes' => ['type' => 'longtext', 'max' => 1000, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'সভা', 'singular' => 'সভা',
            'fields' => ['kind' => 'কীসের সভা', 'kind_words' => 'নিজের কথায়', 'number' => 'কততম সভা', 'day' => 'কোন দিন', 'place' => 'কোথায়', 'notes' => 'নোটিশে আর কিছু লেখার থাকলে'],
            'options' => ['kind' => ['general' => 'সাধারণ সভা', 'annual' => 'বার্ষিক সাধারণ সভা', 'special' => 'বিশেষ সাধারণ সভা', 'committee' => 'কমিটির সভা', 'other' => 'অন্য']],
            'help' => ['number' => 'আগের সভার খাতা দেখে মিলিয়ে নিন।'],
        ],
        'en' => [
            'title' => 'Meetings', 'singular' => 'Meeting',
            'fields' => ['kind' => 'Kind of meeting', 'kind_words' => 'In your own words', 'number' => 'Number of the meeting', 'day' => 'Day', 'place' => 'Place', 'notes' => 'Anything else for the notice'],
            'options' => ['kind' => ['general' => 'General meeting', 'annual' => 'Annual general meeting', 'special' => 'Special general meeting', 'committee' => 'Committee meeting', 'other' => 'Other']],
            'help' => ['number' => 'Compare it with your old book of meetings.'],
        ],
    ],

    'examples' => [
        ['kind' => 'general', 'number' => 1, 'day' => '2026-12-30', 'place' => 'সমিতির অফিস'],
        ['kind' => 'committee', 'number' => 3, 'day' => '2026-12-20', 'place' => 'সভাপতির বাসা'],
    ],
];
