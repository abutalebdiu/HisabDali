<?php

// M49.03 A loan a member asked for (coop_loans): who, how much, how it is paid back, and what was decided.
// Generated with: php artisan hisab:crud coop_loans. Changed by hand after that (batch 30; keep when regenerating): the pages are steps
// (ask, decide, pay out, take), LoanRequests and MemberLoans are the only writers, number, status, charge_paisa and the decision are set by
// them alone, and there is no delete. The money stands in the loan of M13.05 (loan_id) and its vouchers.

return [
    'model' => 'CoopLoan',
    'table' => 'coop_loans',
    'route' => 'coop_loans',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M49.03',
    'permission' => 'community.association.loan',
    'menu' => false,
    'order_by' => ['number' => 'desc'],

    'fields' => [
        'number' => ['type' => 'integer', 'min' => 1, 'max' => 999999],
        'asked_on' => ['type' => 'date', 'required' => true],
        'purpose' => ['type' => 'text', 'max' => 200, 'list' => false],
        'freq' => ['type' => 'select', 'options' => ['weekly', 'monthly', 'once'], 'required' => true],
        'count' => ['type' => 'integer', 'min' => 1, 'max' => 520, 'required' => true],
        'charge_kind' => ['type' => 'select', 'options' => ['none', 'fixed', 'percent'], 'required' => true],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'সদস্যদের ঋণ', 'singular' => 'সদস্যের ঋণ', 'fields' => ['number' => 'আবেদন নম্বর', 'asked_on' => 'আবেদনের তারিখ', 'purpose' => 'কীসের জন্য', 'freq' => 'কিস্তি কবে কবে', 'count' => 'কয়টি কিস্তি', 'charge_kind' => 'সার্ভিস চার্জ', 'note' => 'নোট']],
        'en' => ['title' => 'Loans of members', 'singular' => 'Loan of a member', 'fields' => ['number' => 'Number of the request', 'asked_on' => 'Day of the request', 'purpose' => 'What for', 'freq' => 'How often it is paid back', 'count' => 'How many instalments', 'charge_kind' => 'Service charge', 'note' => 'Note']],
    ],

    'examples' => [
        ['number' => 1, 'asked_on' => '2026-12-20', 'freq' => 'weekly', 'count' => 10, 'charge_kind' => 'none'],
    ],
];
