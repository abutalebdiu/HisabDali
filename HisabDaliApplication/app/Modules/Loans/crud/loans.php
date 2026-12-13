<?php

// M13.05 Loans and দাদন (ঋণ ও দাদন) of one business (SRS R1 Part 4b
// M13.05; pages /panel/loans). Business panel, accounts area.
// Generated with: php artisan hisab:crud loans. Hand-added after
// generating (keep when regenerating): each loan is also an operation
// (operations row of type borrowing, dadan_taken, lending or dadan_given)
// so its vouchers and ledger lines carry its operation_id; the loans row
// keeps the terms (fee, flat charge per instalment, crop promised for a
// দাদন, instalment plan); the balance is read from ledger_lines, never
// typed (FR-M13.05-05); money moves only as vouchers of the types
// loan_received (LR), loan_repayment (LP), loan_given (LG) and
// loan_collected (LC) through App\Modules\Vouchers\Support\Vouchers; a loan
// taken before HisabDali posts an opening_balance voucher (FR-M13.05-04);
// settled and reopened by the system only (FR-M13.05-09); no edit of
// money, only "শর্ত বদলান" (terms) and reversal of a voucher.

return [
    'model' => 'Loan',
    'table' => 'loans',
    'route' => 'loans',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M13.05',
    'permission' => 'core.ledger.loan',
    'order_by' => ['started_on' => 'desc'],

    'fields' => [
        'loan_kind' => ['type' => 'select', 'options' => ['borrowing', 'dadan_taken', 'lending', 'dadan_given'], 'required' => true, 'default' => 'borrowing'],
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'label' => 'name', 'required' => true],
        'code' => ['type' => 'code', 'max' => 20, 'form' => false, 'searchable' => true],
        'name' => ['type' => 'text', 'min' => 2, 'max' => 120, 'required' => true, 'searchable' => true],
        'started_on' => ['type' => 'date', 'required' => true],
        'amount' => ['type' => 'money', 'required' => true],
        'fee' => ['type' => 'money_or_zero', 'list' => false],
        'due_on' => ['type' => 'plan_date', 'list' => false],
        'interest_terms' => ['type' => 'text', 'max' => 200, 'list' => false],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ঋণ ও দাদন',
            'singular' => 'ঋণ',
            'fields' => [
                'loan_kind' => 'কী ধরনের',
                'party_id' => 'কার সাথে',
                'code' => 'নম্বর',
                'name' => 'নাম',
                'started_on' => 'কবে',
                'amount' => 'কত টাকা',
                'fee' => 'ঋণদাতা কেটে রাখলেন',
                'due_on' => 'শোধের শেষ তারিখ',
                'interest_terms' => 'সুদ বা চার্জের শর্ত',
                'notes' => 'নোট',
            ],
            'options' => [
                'loan_kind' => ['borrowing' => 'ঋণ নিলাম', 'dadan_taken' => 'দাদন নিলাম', 'lending' => 'ঋণ দিলাম', 'dadan_given' => 'দাদন দিলাম'],
            ],
        ],
        'en' => [
            'title' => 'Loans and dadon',
            'singular' => 'Loan',
            'fields' => [
                'loan_kind' => 'Kind',
                'party_id' => 'With whom',
                'code' => 'Number',
                'name' => 'Name',
                'started_on' => 'Date',
                'amount' => 'Amount',
                'fee' => 'Fee kept by the lender',
                'due_on' => 'Final due date',
                'interest_terms' => 'Interest or charge terms',
                'notes' => 'Notes',
            ],
            'options' => [
                'loan_kind' => ['borrowing' => 'Loan taken', 'dadan_taken' => 'Dadon taken', 'lending' => 'Loan given', 'dadan_given' => 'Dadon given'],
            ],
        ],
    ],
    'examples' => [
        ['loan_kind' => 'borrowing', 'name' => 'গ্রাম সমিতি – ঋণ ১০/১২/২০২৬', 'started_on' => '2026-12-10', 'amount' => '30000', 'fee' => '300'],
        ['loan_kind' => 'lending', 'name' => 'মতিন – ঋণ ১৩/১২/২০২৬', 'started_on' => '2026-12-13', 'amount' => '8000'],
    ],

    'menu' => false, // PanelMenu links "ঋণ ও দাদন" in the accounts group (reported to the lead)
];
