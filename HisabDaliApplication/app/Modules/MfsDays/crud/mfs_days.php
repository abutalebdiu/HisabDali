<?php

// M65.02 Days of an agent matched at their end. Generated with: php artisan hisab:crud mfs_days. Changed by hand after that (batch 39;
// keep when regenerating): only the list is a plain one. A day is closed on a page made for it (Support\Days is the only writer): what
// should be there comes from the ledger, what is there he types, and a difference is written only when he ticks it. No edit and no delete:
// a day is opened again with a word.

return [
    'model' => 'MfsDay',
    'table' => 'mfs_days',
    'route' => 'mfs_days',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M65.02',
    'permission' => 'commerce.mfs_agent.day.close',
    'menu' => false,
    'order_by' => ['day' => 'desc'],

    'fields' => [
        'day' => ['type' => 'date', 'required' => true, 'editable' => false],
        'difference_paisa' => ['type' => 'money', 'form' => false],
        'state' => ['type' => 'select', 'options' => ['closed', 'opened'], 'form' => false, 'default' => 'closed', 'filter' => true],
        'note' => ['type' => 'text', 'max' => 200, 'list' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'দিন মিলানো', 'singular' => 'দিন', 'fields' => ['day' => 'তারিখ', 'difference_paisa' => 'কম বা বেশি', 'state' => 'অবস্থা', 'note' => 'নোট'], 'options' => ['state' => ['closed' => 'মিলানো', 'opened' => 'আবার খোলা']]],
        'en' => ['title' => 'Matching the day', 'singular' => 'Day', 'fields' => ['day' => 'Date', 'difference_paisa' => 'Short or over', 'state' => 'State', 'note' => 'Note'], 'options' => ['state' => ['closed' => 'Matched', 'opened' => 'Opened again']]],
    ],

    'examples' => [['day' => '2026-12-28'], ['day' => '2026-12-27']],
];
