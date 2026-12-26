<?php

// M62.05 A season of a shop (Eid, Puja, New Year) with its days, typed by the shop. Definition for: php artisan hisab:crud eid_seasons.
// Changed by hand after that (batch 38; keep when regenerating): written by Support\Seasons (called off instead of deleted, two seasons never
// overlap), the name is offered as a list, and the page of a season shows its sales, discounts and what is left.

return [
    'model' => 'EidSeason',
    'table' => 'eid_seasons',
    'route' => 'eid_seasons',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M62.05',
    'permission' => 'commerce.tailoring.season',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'year_words' => ['type' => 'text', 'max' => 20],
        'starts_on' => ['type' => 'date', 'required' => true, 'list' => true],
        'ends_on' => ['type' => 'date', 'required' => true, 'list' => true, 'help' => true],
        'target' => ['type' => 'money', 'help' => true],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ঈদের বিক্রি ও ছাড়',
            'singular' => 'মৌসুম',
            'fields' => ['name' => 'মৌসুমের নাম', 'year_words' => 'সাল', 'starts_on' => 'শুরু', 'ends_on' => 'শেষ', 'target' => 'কত টাকার বিক্রি আশা করেন', 'note' => 'নোট'],
            'help' => ['ends_on' => 'ঈদ কবে তা চাঁদ দেখে ঠিক হয়। তারিখ বদলালে পরে এখানে ঠিক করে নিন।', 'target' => 'না লিখলেও চলে।'],
        ],
        'en' => [
            'title' => 'Eid sales and discounts',
            'singular' => 'Season',
            'fields' => ['name' => 'Name of the season', 'year_words' => 'Year', 'starts_on' => 'From', 'ends_on' => 'Until', 'target' => 'Sales you hope for', 'note' => 'Note'],
            'help' => ['ends_on' => 'The moon decides the day of Eid. If it moves, put the day right here later.', 'target' => 'May stay empty.'],
        ],
    ],

    'examples' => [
        ['name' => 'ঈদুল ফিতর', 'year_words' => '২০২৭', 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-31'],
        ['name' => 'নববর্ষ', 'year_words' => '১৪৩৪', 'starts_on' => '2027-04-01', 'ends_on' => '2027-04-14'],
    ],
];
