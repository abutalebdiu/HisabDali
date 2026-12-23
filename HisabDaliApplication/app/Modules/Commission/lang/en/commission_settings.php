<?php

// M18.02, M18.09, M18.12 The commission settings page in English. Added by hand (batch 14).

return [
    'title' => 'Commission settings',
    'intro' => 'How HisabDali\'s share of goods sold online is worked out and when it is due. Buyers pay the seller; HisabDali holds no seller\'s money.',
    'now' => 'Now',
    'on' => 'On',
    'off' => 'Off',
    'saved' => 'Settings saved.',
    'save' => 'Save',
    'default' => 'Starts at :value.',
    'no_rule' => 'Commission is on, but no rule counts today. Without a rule the commission is 0.',
    'to_rules' => 'Rules page',
    'fields' => [
        'enabled' => 'Commission on',
        'vat_percent' => 'VAT on the commission (%)',
        'tax_percent' => 'Tax at source (%)',
        'due_limit' => 'How much may stay unpaid (৳)',
        'warn_percent' => 'Warn at this percent of the limit (%)',
        'limit_days' => 'Days over the limit before products and new service bookings stop',
        'pay_days' => 'Days to pay an invoice',
        'change_reason' => 'Why you change it',
    ],
    'help' => [
        'enabled' => 'Only new orders after this get commission. Earlier orders do not change.',
        'vat_percent' => 'Only when HisabDali is registered for VAT. Check with your adviser.',
        'tax_percent' => 'Of the price of the goods sold. Keep it 0 until you have checked with your adviser.',
        'due_limit' => '0 = no limit. One seller can get another limit on their own page.',
        'warn_percent' => 'The seller is told when this much is unpaid.',
        'limit_days' => '0 = as soon as they are over it. After paying they are on again.',
        'pay_days' => 'Invoices are made on the 1st of the month. Without payment in these days products and new service bookings stop.',
        'change_reason' => 'This stays in the record.',
    ],
    'errors' => [
        'bin' => 'Give HisabDali\'s BIN in the fee settings first, then VAT can be charged.',
    ],
    'groups' => [
        'switch' => 'On or off',
        'tax' => 'VAT and tax',
        'limit' => 'Limit and time to pay',
        'reason' => 'Reason',
    ],
    'audit' => [
        'updated' => ':count commission settings changed',
    ],
];
