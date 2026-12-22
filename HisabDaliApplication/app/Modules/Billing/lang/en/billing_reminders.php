<?php

// M32.12, M32.06, M32.11 What the owner is told about the trial, the extra time, the limit and a new price:
// in the app (title, body) and by HisabDali's own SMS (sms). Words in English. Added by hand.

return [
    'trial' => [
        'title' => 'Trial ending',
        'body' => 'The trial of :business ends on :date (:days days left). Pay ৳:amount to keep it running. If not, everything works until :until, then only viewing, Excel and print. None of your data is deleted.',
        'sms' => 'HisabDali: trial of :business ends :date (:days days). Pay Tk :amount in the app to go on. No data is deleted.',
    ],
    'trial_today' => [
        'title' => 'Last day of the trial',
        'body' => 'Today is the last day of the trial of :business. Pay ৳:amount to keep it running. If not, everything works until :until, then only viewing, Excel and print. None of your data is deleted.',
        'sms' => 'HisabDali: last trial day of :business. Pay Tk :amount in the app to go on. No data is deleted.',
    ],
    'trial_free' => [
        'title' => 'Trial ending',
        'body' => 'The trial of :business ends on :date. Your plan stays free after that; there is nothing to pay.',
        'sms' => 'HisabDali: trial of :business ends :date. It stays free after that.',
    ],
    'grace' => [
        'title' => 'Your fee is due',
        'body' => 'The fee of :business, ৳:amount, is due. Everything works until :date, then only viewing, Excel and print.',
        'sms' => 'HisabDali: fee of :business, Tk :amount, is due. Everything works until :date. Please pay in the app.',
    ],
    'grace_end' => [
        'title' => ':days days until new entries stop',
        'body' => 'The fee of :business, ৳:amount, is still due. After :date new entries stop; they start again as soon as you pay. None of your data is deleted.',
        'sms' => 'HisabDali: fee of :business, Tk :amount, is due. New entries stop after :date. Please pay in the app.',
    ],
    'grace_today' => [
        'title' => 'New entries stop after today',
        'body' => 'The fee of :business, ৳:amount, is due. After today only viewing, Excel and print work; everything starts again as soon as you pay. None of your data is deleted.',
        'sms' => 'HisabDali: fee of :business, Tk :amount, is due. New entries stop after today. Please pay in the app.',
    ],
    'limited' => [
        'title' => 'Viewing only for now',
        'body' => 'The fee of :business is unpaid, so new entries have stopped. Viewing, Excel and print still work. Everything starts again as soon as you pay. All your data is safe.',
        'sms' => 'HisabDali: fee unpaid, so new entries in :business have stopped. They start again as soon as you pay. Your data is safe.',
    ],
    'price' => [
        'title' => 'Your monthly fee is changing',
        'body' => 'From :date the monthly fee of :business is ৳:price instead of ৳:old. The bill of this month does not change.',
        'sms' => 'HisabDali: from :date the monthly fee of :business is Tk :price.',
    ],
    'free_end' => [
        'title' => 'Your free time is ending',
        'body' => 'From :date the monthly fee of :business is ৳:price. It is free until then.',
        'sms' => 'HisabDali: from :date the monthly fee of :business is Tk :price.',
    ],
    'log' => [
        'title' => 'What the owner was told',
        'empty' => 'Nothing sent yet.',
        'kinds' => [
            'trial' => 'Trial ending',
            'grace' => 'Fee due',
            'grace_end' => 'Extra time ending',
            'limited' => 'Limited',
            'price' => 'Price changing',
            'free_end' => 'Free time ending',
        ],
        'in_app' => 'In the app',
        'sms' => [
            'none' => 'No SMS',
            'sent' => 'SMS sent',
            'failed' => 'SMS failed',
        ],
    ],
];
