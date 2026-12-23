<?php

// M48.01 Committees of a mosque (committees; an association, a building or a club can use them later: M49 to M51). Pages /panel/committees.
// Generated with: php artisan hisab:crud committees. Changed by hand after that (batch 29; keep when regenerating): Support\Committees is
// the only writer, one managing committee at a time, its people and posts, copy of an old one, end and open again, print, module:M48.

return [
    'model' => 'Committee',
    'table' => 'committees',
    'route' => 'committees',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M48.01',
    'permission' => 'community.mosque.committee',
    'menu' => false,
    'order_by' => ['from_on' => 'desc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 100, 'required' => true, 'searchable' => true, 'help' => true],
        'kind' => ['type' => 'select', 'options' => ['managing', 'building', 'other'], 'required' => true, 'default' => 'managing'],
        'kind_words' => ['type' => 'text', 'max' => 60, 'list' => false],
        'from_on' => ['type' => 'date', 'required' => true],
        'until_on' => ['type' => 'plan_date', 'help' => true],
        'approved_by' => ['type' => 'text', 'max' => 150, 'list' => false, 'help' => true],
        'notes' => ['type' => 'longtext', 'max' => 1000, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কমিটি', 'singular' => 'কমিটি',
            'fields' => ['name' => 'কমিটির নাম', 'kind' => 'কীসের কমিটি', 'kind_words' => 'নিজের কথায়', 'from_on' => 'শুরুর তারিখ', 'until_on' => 'মেয়াদ শেষ হওয়ার কথা', 'approved_by' => 'কে অনুমোদন দিয়েছেন', 'notes' => 'আর কিছু লেখার থাকলে'],
            'options' => ['kind' => ['managing' => 'পরিচালনা কমিটি', 'building' => 'নির্মাণ কমিটি', 'other' => 'অন্য']],
            'help' => ['name' => 'যেমন: পরিচালনা কমিটি ২০২৬ থেকে ২০২৯', 'until_on' => 'মেয়াদ ঠিক করা না থাকলে খালি রাখুন।', 'approved_by' => 'যেমন: মুসল্লিদের সভা, ওয়াকফ প্রশাসন'],
        ],
        'en' => [
            'title' => 'Committees', 'singular' => 'Committee',
            'fields' => ['name' => 'Name of the committee', 'kind' => 'What it is for', 'kind_words' => 'In your own words', 'from_on' => 'Began on', 'until_on' => 'Planned to end on', 'approved_by' => 'Approved by', 'notes' => 'Anything else'],
            'options' => ['kind' => ['managing' => 'Managing committee', 'building' => 'Building committee', 'other' => 'Other']],
            'help' => ['name' => 'For example: Managing committee 2026 to 2029', 'until_on' => 'Leave it empty when no end was agreed.', 'approved_by' => 'For example: a meeting of the worshippers, the Waqf administration'],
        ],
    ],

    'examples' => [
        ['name' => 'পরিচালনা কমিটি', 'kind' => 'managing', 'from_on' => '2026-01-10'],
        ['name' => 'মিনার নির্মাণ কমিটি', 'kind' => 'building', 'from_on' => '2026-03-01'],
    ],
];
