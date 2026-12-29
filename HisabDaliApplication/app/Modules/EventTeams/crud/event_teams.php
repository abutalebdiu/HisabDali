<?php

// M68.04 Cooks and hired teams of a caterer or community centre. Definition for: php artisan hisab:crud event_teams.
// Changed by hand after that (batch 40; keep when regenerating): the party (a supplier) is picked or made with a name, written by Support\Teams,
// the page of a team shows its jobs and what it is owed, a team with jobs is not deleted.

return [
    'model' => 'EventTeam',
    'table' => 'event_teams',
    'route' => 'event_teams',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M68.04',
    'permission' => 'service.events.cost',
    'menu' => false,
    'order_by' => ['trade' => 'asc'],

    'fields' => [
        'trade' => ['type' => 'select', 'options' => ['cook', 'waiter', 'decorator', 'sound', 'flower', 'photo', 'other'], 'required' => true, 'list' => true, 'default' => 'cook'],
        'usual_rate' => ['type' => 'text', 'max' => 120, 'help' => true],
        'note' => ['type' => 'text', 'max' => 200, 'searchable' => true],
        'is_active' => ['type' => 'boolean', 'default' => true, 'list' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বাবুর্চি ও ভাড়া করা দল',
            'singular' => 'দল',
            'fields' => ['trade' => 'কী কাজ', 'usual_rate' => 'সাধারণত কত নেন', 'note' => 'নোট', 'is_active' => 'এখনও ডাকি'],
            'options' => ['trade' => ['cook' => 'বাবুর্চি', 'waiter' => 'পরিবেশনকারী', 'decorator' => 'ডেকোরেটর', 'sound' => 'সাউন্ড ও লাইট', 'flower' => 'ফুল', 'photo' => 'ফটোগ্রাফার', 'other' => 'অন্য']],
            'help' => ['usual_rate' => 'নিজের কথায় লিখুন, যেমন হাঁড়ি হিসাবে নেন।'],
        ],
        'en' => [
            'title' => 'Cooks and hired teams',
            'singular' => 'Team',
            'fields' => ['trade' => 'Kind of work', 'usual_rate' => 'What they usually take', 'note' => 'Note', 'is_active' => 'Still called'],
            'options' => ['trade' => ['cook' => 'Cook', 'waiter' => 'Servers', 'decorator' => 'Decorator', 'sound' => 'Sound and light', 'flower' => 'Flowers', 'photo' => 'Photographer', 'other' => 'Other']],
            'help' => ['usual_rate' => 'In your own words, such as by the pot.'],
        ],
    ],

    'examples' => [
        ['trade' => 'cook', 'is_active' => true],
        ['trade' => 'sound', 'is_active' => true],
    ],
];
