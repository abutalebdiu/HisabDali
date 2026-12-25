<?php

// M54.03 Turns for the bazar (mess_turns). Pages /panel/mess_turns.
// Generated with: php artisan hisab:crud mess_turns. Changed by hand after that (batch 33; keep when regenerating): Support\Turns is the only
// writer, the member is picked from who is in the mess, no two turns lie over each other, the list goes month by month, and a time is planned
// in one go, two turns are swapped, a turn is marked as done and the list is printed for the wall. Only with module M54.

return [
    'model' => 'MessTurn',
    'table' => 'mess_turns',
    'route' => 'mess_turns',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M54.03',
    'permission' => 'home.mess.meal',
    'menu' => false,
    'order_by' => ['from_on' => 'asc'],

    'fields' => [
        // Becomes the pick list of members (member_id) by hand; the generator wants a text to search.
        'member' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true],
        'from_on' => ['type' => 'plan_date', 'required' => true],
        'until_on' => ['type' => 'plan_date', 'required' => true, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বাজারের পালা', 'singular' => 'পালা',
            'fields' => ['member' => 'কার পালা', 'from_on' => 'কবে থেকে', 'until_on' => 'কবে পর্যন্ত'],
            'help' => ['until_on' => 'এক দিনের পালা হলে একই তারিখ দিন।'],
        ],
        'en' => [
            'title' => 'Bazar turns', 'singular' => 'Turn',
            'fields' => ['member' => 'Whose turn', 'from_on' => 'From', 'until_on' => 'Until'],
            'help' => ['until_on' => 'For a turn of one day give the same date.'],
        ],
    ],

    'examples' => [
        ['member' => 'রফিক', 'from_on' => '2026-12-24', 'until_on' => '2026-12-25'],
        ['member' => 'করিম', 'from_on' => '2026-12-26', 'until_on' => '2026-12-27'],
    ],
];
