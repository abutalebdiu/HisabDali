<?php

// M32.07 AI credit settings, tabs and the wallets page: words in English. Added by hand.

return [
    'title' => 'AI credit settings',
    'intro' => 'Each business gets :free free AI drafts a month (change it in the AI settings). After that, credit is used.',
    'nav_label' => 'AI credit pages',
    'nav' => [
        'packs' => 'Packs and prices',
        'payments' => 'Payment check',
        'wallets' => 'Business credit',
        'grants' => 'Free and corrections',
        'settings' => 'Settings',
    ],
    'cost_title' => 'Credits per draft',
    'cost_help' => 'Leave a feature blank to use the usual number.',
    'fields' => [
        'selling' => 'Businesses can buy credit',
        'default_cost' => 'Usual draft',
        'costs' => 'Credits',
        'low_balance_alert' => 'Tell the owner when this many are left',
        'change_reason' => 'Why the change',
    ],
    'help' => [
        'selling' => 'When off, no new orders can be made; bought credit still works.',
        'low_balance_alert' => 'With 0, the owner is told only when it is used up.',
        'change_reason' => 'Kept in the change log.',
    ],
    'saved' => 'Settings changed',
    'no_change' => 'Nothing was changed',
    'audit' => ':count AI credit settings changed',
    'wallets' => [
        'title' => 'Business AI credit',
        'intro' => 'How much credit each business has. Put a mistake right with a correction.',
        'left' => 'Still to be used',
        'bought' => 'Bought',
        'given' => 'Given for free',
        'used' => 'Used',
        'paid' => 'Sales',
        'search_placeholder' => 'Business name',
        'empty' => 'No business has credit yet.',
        'changed_on' => 'Last change :date',
    ],
];
