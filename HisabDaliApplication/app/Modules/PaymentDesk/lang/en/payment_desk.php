<?php

// M24.08 Money of payments at a glance, in English. Added by hand (batch 16).

return [
    'title' => 'Payments at a glance',
    'todo_title' => 'What waits for you',
    'nothing' => 'Nothing to do now.',
    'todo' => [
        'review' => ':count payments to look at and decide', 'refund_late' => ':count refunds are past their time', 'refund_due' => ':count refunds to send', 'accounts' => ':count sellers\' accounts to check',
        'payout_draft' => ':count payout drafts to approve', 'payout_approved' => ':count approved payouts to send', 'safe_deals' => 'Money of :count safe deals has to be sent', 'statements' => ':count gateway lists are not finished', 'disputes' => ':count sellers did not pay a dispute back in time',
    ],
    'compared' => ':way: compared up to :day.',
    'never_compared' => ':way: never compared yet.',
    'now_title' => 'What the companies should hold now',
    'now_help' => 'Compare it with the page of the company. HisabDali\'s own fees are not in it.',
    'no_money' => 'Nobody\'s money is held.',
    'money' => 'Which money', 'moneys' => ['real' => 'Real money', 'test' => 'Test money'],
    'no_flow' => 'Nothing in this time.',
    'sum' => 'Total',
    'columns' => [
        'day' => 'Day', 'n' => 'Payments', 'paid' => 'Came', 'orders' => 'For orders and services', 'own' => 'HisabDali fees, SMS, credit', 'back' => 'Paid back', 'sent' => 'Sent to sellers', 'kept' => 'Commission and fees kept',
        'now_held' => 'Still held', 'now_due' => 'May go to sellers', 'now_back' => 'To pay back', 'now_total' => 'Total',
    ],
];
