<?php

// M13.17 Petty cash and staff cash (খুচরা ক্যাশ ও স্টাফের হাতের টাকা) of one
// business (SRS R1 Part 7 §7.6; pages /panel/petty_cash and
// /panel/staff_cash). Business panel, accounts area.
// Generated with: php artisan hisab:crud petty_cash. Hand-added after
// generating (keep when regenerating): each box is ALSO a cash payment
// account (subtype cash under 1010, made by Cashbook MoneyAccounts), whose
// name is the box name; this table keeps the custodian, the fixed amount
// and the alert; the balance is read from the ledger; top-up is an
// account_transfer voucher; staff advances (staff_advance, SV) and their
// settlement (staff_settlement, SS) post on 1130 with a worker party;
// no delete (the account is archived in Cashbook when empty).

return [
    'model' => 'PettyCashBox',
    'table' => 'petty_cash_settings',
    'route' => 'petty_cash',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M13.17',
    'permission' => 'core.ledger.petty',
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true],
        'custodian_member_id' => ['type' => 'relation', 'model' => 'Membership', 'table' => 'memberships', 'label' => 'id', 'required' => true],
        'float_amount' => ['type' => 'money', 'required' => true],
        'low_alert_amount' => ['type' => 'money_or_zero'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'খুচরা খরচের ক্যাশ',
            'singular' => 'খুচরা ক্যাশ',
            'fields' => [
                'name' => 'নাম',
                'custodian_member_id' => 'কার কাছে থাকে',
                'float_amount' => 'নির্দিষ্ট অঙ্ক',
                'low_alert_amount' => 'কম হলে জানাও',
            ],
        ],
        'en' => [
            'title' => 'Petty cash',
            'singular' => 'Petty cash box',
            'fields' => [
                'name' => 'Name',
                'custodian_member_id' => 'Kept by',
                'float_amount' => 'Fixed amount',
                'low_alert_amount' => 'Alert below',
            ],
        ],
    ],
    'examples' => [
        ['name' => 'খুচরা খরচের ক্যাশ', 'float_amount' => '5000', 'low_alert_amount' => '1000'],
        ['name' => 'গুদামের খুচরা ক্যাশ', 'float_amount' => '3000'],
    ],

    'menu' => false, // PanelMenu links "খুচরা ক্যাশ" and "স্টাফের হাতে টাকা" in the accounts group (reported to the lead)
];
