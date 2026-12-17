<?php

// M13.15 Cheque register and post-dated cheques (চেক রেজিস্টার ও পিডিসি) of one
// business: cheques received from buyers and issued to suppliers, with bank,
// branch, number, cheque date, amount and the business's own bank account
// (pages /panel/cheques). Business panel, accounts area.
// Generated with: php artisan hisab:crud cheques. Hand-added after generating
// (keep when regenerating): the status flow pending → deposited → cleared /
// bounced → returned / cancelled with dates and a history table
// (cheque_events) and audit; money is posted ONLY when a cheque clears (a
// received cheque through SalesService::createCollection, an issued one
// through PurchaseBook::payment) and a bounce after clearing reverses that
// voucher; the optional photo; the PDC list with filters and totals; the
// daily reminder job (ChequeReminders); no delete (cancel instead); edit
// only while nothing is posted.

return [
    'model' => 'Cheque',
    'table' => 'cheques',
    'route' => 'cheques',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M13.15',
    'permission' => 'core.ledger.cheque',
    'order_by' => ['cheque_date' => 'asc'],

    'fields' => [
        'direction' => ['type' => 'select', 'options' => ['received', 'issued'], 'required' => true, 'default' => 'received', 'editable' => false],
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'label' => 'name', 'required' => true],
        'bank_name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true],
        'branch' => ['type' => 'text', 'max' => 80, 'list' => false],
        'cheque_no' => ['type' => 'text', 'max' => 30, 'required' => true, 'searchable' => true],
        'cheque_date' => ['type' => 'plan_date', 'required' => true],
        'entry_date' => ['type' => 'date', 'required' => true, 'list' => false],
        'amount' => ['type' => 'money', 'required' => true],
        'money_account_id' => ['type' => 'relation', 'model' => 'Account', 'table' => 'accounts', 'list' => false],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'চেক রেজিস্টার',
            'singular' => 'চেক',
            'fields' => [
                'direction' => 'চেক কোন দিকে',
                'party_id' => 'পার্টি',
                'bank_name' => 'ব্যাংকের নাম',
                'branch' => 'শাখা',
                'cheque_no' => 'চেক নম্বর',
                'cheque_date' => 'চেকের তারিখ',
                'entry_date' => 'পাওয়া/দেওয়ার তারিখ',
                'amount' => 'টাকার পরিমাণ',
                'money_account_id' => 'আমাদের ব্যাংক হিসাব',
                'note' => 'নোট',
            ],
            'options' => [
                'direction' => ['received' => 'পাওয়া চেক (ক্রেতার কাছ থেকে)', 'issued' => 'দেওয়া চেক (সরবরাহকারীকে)'],
            ],
            'help' => [
                'cheque_date' => 'চেকে লেখা তারিখ; পরের তারিখ হলে এটি পোস্ট-ডেটেড চেক (পিডিসি)।',
                'money_account_id' => 'পাওয়া চেক কোন ব্যাংকে জমা হবে, বা দেওয়া চেক কোন ব্যাংক থেকে কাটা।',
            ],
        ],
        'en' => [
            'title' => 'Cheque register',
            'singular' => 'Cheque',
            'fields' => [
                'direction' => 'Direction',
                'party_id' => 'Party',
                'bank_name' => 'Bank name',
                'branch' => 'Branch',
                'cheque_no' => 'Cheque no.',
                'cheque_date' => 'Cheque date',
                'entry_date' => 'Received/issued on',
                'amount' => 'Amount',
                'money_account_id' => 'Our bank account',
                'note' => 'Note',
            ],
            'options' => [
                'direction' => ['received' => 'Received (from a buyer)', 'issued' => 'Issued (to a supplier)'],
            ],
            'help' => [
                'cheque_date' => 'The date written on the cheque; a later date makes it a post-dated cheque (PDC).',
                'money_account_id' => 'The bank a received cheque goes into, or the bank an issued cheque is drawn on.',
            ],
        ],
    ],
    'examples' => [
        ['direction' => 'received', 'bank_name' => 'সোনালী ব্যাংক', 'branch' => 'সাভার', 'cheque_no' => '1234567', 'cheque_date' => '2026-12-31', 'entry_date' => '2026-12-17', 'amount' => '25000', 'note' => 'ডিসেম্বরের বাকি'],
        ['direction' => 'received', 'bank_name' => 'Dutch-Bangla Bank', 'branch' => 'Motijheel', 'cheque_no' => '7654321', 'cheque_date' => '2027-01-10', 'entry_date' => '2026-12-16', 'amount' => '12000.50'],
    ],

    'menu' => false, // PanelMenu links "চেক রেজিস্টার" and "পিডিসি" in the accounts group (wiring C)
];
