<?php

// M41.03 Regular dues: subscriptions (M48.02) and savings (M49.02). Batch 30.
return [
    'titles' => ['subscription' => 'Regular subscription', 'saving' => 'Savings of a member'],
    'freqs' => ['weekly' => 'Every week', 'monthly' => 'Every month', 'yearly' => 'Every year'],
    'errors' => [
        'amount' => 'Write the amount.',
        'freq' => 'Choose week, month or year.',
        'there' => 'This person has an agreement already. Change or end that one.',
        'ended' => 'This agreement ended before that day.',
        'day' => 'Nothing is due on this day.',
    ],
];
