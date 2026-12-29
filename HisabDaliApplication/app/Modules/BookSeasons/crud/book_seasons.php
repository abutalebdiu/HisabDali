<?php

// M66.04 The season of a book shop at the start of the year. Definition for: php artisan hisab:crud book_seasons.
// Changed by hand after that (batch 40; keep when regenerating): written by Support\BookSeasonBook, closed instead of deleted, and the page of a
// season is the plan: what sold a year before, what is on hand, what the schools asked for, what to buy, and what is left after it.

return [
    'model' => 'BookSeason',
    'table' => 'book_seasons',
    'route' => 'book_seasons',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M66.04',
    'permission' => 'commerce.book_shop.season',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'starts_on' => ['type' => 'date', 'required' => true],
        'ends_on' => ['type' => 'date', 'required' => true],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
        'state' => ['type' => 'select', 'options' => ['open', 'closed'], 'form' => false, 'default' => 'open'],
    ],

    'labels' => [
        'bn' => ['title' => 'বছরের শুরুর মৌসুম', 'singular' => 'মৌসুম', 'fields' => ['name' => 'মৌসুমের নাম', 'starts_on' => 'শুরু', 'ends_on' => 'শেষ', 'note' => 'নোট', 'state' => 'অবস্থা'], 'options' => ['state' => ['open' => 'চলছে', 'closed' => 'শেষ করা']]],
        'en' => ['title' => 'Season at the start of the year', 'singular' => 'Season', 'fields' => ['name' => 'Name of the season', 'starts_on' => 'From', 'ends_on' => 'Until', 'note' => 'Note', 'state' => 'State'], 'options' => ['state' => ['open' => 'Open', 'closed' => 'Closed']]],
    ],

    'examples' => [
        ['name' => 'নতুন বছর ২০২৭', 'starts_on' => '2026-12-01', 'ends_on' => '2027-02-28'],
        ['name' => 'নতুন বছর ২০২৬', 'starts_on' => '2025-12-01', 'ends_on' => '2026-02-28'],
    ],
];
