<?php

// M13.16 Bank reconciliation (ব্যাংক মেলানো) of one business: one row per
// statement of one bank or mobile-money account and one period (pages
// /panel/bank_recon). Business panel, accounts area.
// Generated with: php artisan hisab:crud bank_recons. Hand-added after
// generating (keep when regenerating): the statement's lines (from a CSV or
// Excel file, or typed), matching with the ledger, entries for charges and
// interest, the closing sheet, finishing and opening again (batch 15).

return [
    'model' => 'BankRecon',
    'table' => 'bank_recons',
    'route' => 'bank_recon',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M13.16',
    'permission' => 'core.ledger.bank_recon',
    'order_by' => ['ends_on' => 'desc'],

    'fields' => [
        'account_id' => ['type' => 'relation', 'model' => 'Account', 'table' => 'accounts', 'required' => true],
        'starts_on' => ['type' => 'date', 'required' => true],
        'ends_on' => ['type' => 'date', 'required' => true],
        'opening' => ['type' => 'money', 'required' => true],
        'closing' => ['type' => 'money', 'required' => true],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ব্যাংক মেলানো',
            'singular' => 'স্টেটমেন্ট',
            'fields' => [
                'account_id' => 'কোন অ্যাকাউন্ট',
                'starts_on' => 'স্টেটমেন্ট শুরু',
                'ends_on' => 'স্টেটমেন্ট শেষ',
                'opening' => 'শুরুর ব্যালেন্স',
                'closing' => 'শেষের ব্যালেন্স',
                'note' => 'নোট',
            ],
        ],
        'en' => [
            'title' => 'Bank reconciliation',
            'singular' => 'Statement',
            'fields' => [
                'account_id' => 'Account',
                'starts_on' => 'Statement from',
                'ends_on' => 'Statement to',
                'opening' => 'Opening balance',
                'closing' => 'Closing balance',
                'note' => 'Note',
            ],
        ],
    ],

    'menu' => false, // PanelMenu links it in the accounts group
];
