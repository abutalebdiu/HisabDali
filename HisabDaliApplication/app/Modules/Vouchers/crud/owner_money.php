<?php

// M13.09 Owner money (মালিকের টাকা): the owner puts money in or takes it
// out, and sends money to another own business (SRS R1 Part 4b M13.09,
// pages PG-A52, PG-W18). Owner only.
// Generated with: php artisan hisab:crud owner_money. Hand-added after
// generating (keep when regenerating): "মালিক টাকা দিলেন / নিলেন" is one
// owner_money voucher with meta.direction in/out (numbers OC-… / OD-…),
// posted Dr cash / Cr 3010 or Dr 3020 / Cr cash; "অন্য ব্যবসায় পাঠানো" is
// an inter_business pair made by InterBusiness::send (one voucher in each
// business, same pair_id, owner of both, FR-M13.09-05 to -08); the list
// shows the year's totals in and out and the net sent to each other
// business (FR-M13.09 workflow 4); the warning when a drawing is more than
// the account holds (MSG-M13.09-04); no edit or delete, reverse from the
// voucher page (a pair is reversed together).

return [
    'model' => 'Voucher',
    'table' => 'vouchers',
    'route' => 'owner_money',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M13.09',
    'permission' => 'core.ledger.owner_money',
    'order_by' => ['voucher_date' => 'desc'],

    'fields' => [
        'direction' => ['type' => 'select', 'options' => ['in', 'out', 'other_business'], 'required' => true, 'default' => 'out'],
        'voucher_date' => ['type' => 'date', 'required' => true],
        'account_id' => ['type' => 'relation', 'model' => 'Account', 'table' => 'accounts', 'required' => true],
        'amount' => ['type' => 'money', 'required' => true],
        'counterpart_business_id' => ['type' => 'relation', 'model' => 'Business', 'table' => 'businesses', 'list' => false],
        'counterpart_account_id' => ['type' => 'relation', 'model' => 'Account', 'table' => 'accounts', 'list' => false],
        'number' => ['type' => 'code', 'max' => 30, 'form' => false, 'searchable' => true],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'মালিকের টাকা',
            'singular' => 'মালিকের টাকার এন্ট্রি',
            'fields' => [
                'direction' => 'কী হলো',
                'voucher_date' => 'তারিখ',
                'account_id' => 'কোন হিসাবে / কোন হিসাব থেকে',
                'amount' => 'কত টাকা',
                'counterpart_business_id' => 'কোন ব্যবসায়',
                'counterpart_account_id' => 'সেখানে কোন হিসাবে',
                'number' => 'নম্বর',
                'notes' => 'নোট',
            ],
            'options' => [
                'direction' => ['in' => 'মালিক টাকা দিলেন', 'out' => 'মালিক টাকা নিলেন', 'other_business' => 'অন্য ব্যবসায় পাঠানো'],
            ],
        ],
        'en' => [
            'title' => 'Owner money',
            'singular' => 'Owner money entry',
            'fields' => [
                'direction' => 'What happened',
                'voucher_date' => 'Date',
                'account_id' => 'Into / from account',
                'amount' => 'Amount',
                'counterpart_business_id' => 'To which business',
                'counterpart_account_id' => 'Into which account there',
                'number' => 'Number',
                'notes' => 'Note',
            ],
            'options' => [
                'direction' => ['in' => 'Owner put money in', 'out' => 'Owner took money out', 'other_business' => 'Send to another own business'],
            ],
        ],
    ],

    'examples' => [
        ['direction' => 'in', 'voucher_date' => '2026-12-11', 'amount' => '5000.00', 'notes' => 'নিজের সঞ্চয় থেকে সার কেনার জন্য'],
        ['direction' => 'out', 'voucher_date' => '2026-12-12', 'amount' => '3000.00', 'notes' => 'পরিবারের খরচ'],
    ],

    'menu' => false,
];
