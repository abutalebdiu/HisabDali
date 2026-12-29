<?php

// M72.01 Seasons of a brick kiln. Generated with: php artisan hisab:crud brick_seasons. Changed by hand after that (batch 42; keep when
// regenerating): only the list and the form started here. A season is an operation (brick_season) with states: written by
// Support\Seasons. Raw bricks, rounds of the kiln and what came out are pages of a process, written by hand.

return [
    'model' => 'BrickSeason',
    'table' => 'brick_seasons',
    'route' => 'brick_seasons',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M72.01',
    'permission' => 'commerce.brick.season',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'name' => ['type' => 'text', 'required' => true, 'max' => 60, 'searchable' => true],
        'starts_on' => ['type' => 'date', 'required' => true],
        'ends_on' => ['type' => 'date'],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'ভাটার মৌসুম', 'singular' => 'মৌসুম', 'fields' => ['name' => 'মৌসুমের নাম', 'starts_on' => 'কবে শুরু', 'ends_on' => 'কবে শেষ হবে (আন্দাজ)', 'note' => 'আর কোনো কথা']],
        'en' => ['title' => 'Seasons of the kiln', 'singular' => 'Season', 'fields' => ['name' => 'Name of the season', 'starts_on' => 'Starts on', 'ends_on' => 'Ends about', 'note' => 'Other words']],
    ],

    'examples' => [
        ['name' => '২০২৫-২৬', 'starts_on' => '2025-11-01', 'ends_on' => '2026-05-15'],
        ['name' => '২০২৬-২৭', 'starts_on' => '2026-11-01', 'ends_on' => '2027-05-15'],
    ],
];
