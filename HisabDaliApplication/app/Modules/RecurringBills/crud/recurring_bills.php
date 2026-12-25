<?php

// M13.13 Recurring expenses and bills (নিয়মিত খরচ ও বিল) of one business
// (SRS R1 Part 7 §7.4; pages /panel/recurring-bills, PG-A70 template and
// PG-A71 mark paid). Business panel, accounts area.
// Generated with: php artisan hisab:crud recurring_bills. Hand-added after
// generating (keep when regenerating): the runs table recurring_bill_runs
// (one row per due date, made by Support/BillScheduler::run at 06:00), the
// money of a run only through vouchers (an ordinary `expense` EX voucher;
// a `payable` run posts the EX with the whole amount due to the party on
// 2010 and is paid with a `supplier_payment` SP voucher), reminders
// before the last date (stand-in: log and the list on the page), archive
// instead of delete, changes reach future runs only (BR-M13.13-04).

return [
    'model' => 'RecurringBill',
    'table' => 'recurring_bills',
    'route' => 'recurring_bills',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M13.13',
    'permission' => 'core.ledger.bill',
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true],
        'bill_kind' => ['type' => 'select', 'options' => ['rent', 'electricity', 'gas', 'water', 'internet', 'mobile', 'service_charge', 'school', 'instalment', 'card', 'other'], 'required' => true, 'default' => 'rent'],
        'expense_account_id' => ['type' => 'relation', 'model' => 'Account', 'table' => 'accounts', 'label' => 'name_bn', 'required' => true],
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'label' => 'name'],
        'frequency' => ['type' => 'select', 'options' => ['monthly', 'quarterly', 'yearly', 'every_n_days'], 'required' => true, 'default' => 'monthly'],
        'interval_days' => ['type' => 'integer', 'list' => false],
        'day_of_month' => ['type' => 'integer', 'list' => false],
        'month_of_year' => ['type' => 'integer', 'list' => false],
        'starts_on' => ['type' => 'plan_date', 'required' => true],
        'ends_on' => ['type' => 'plan_date', 'list' => false],
        'amount_kind' => ['type' => 'select', 'options' => ['fixed', 'variable'], 'required' => true, 'default' => 'fixed'],
        'amount' => ['type' => 'money'],
        'estimated_amount' => ['type' => 'money', 'list' => false],
        'due_after_days' => ['type' => 'integer', 'required' => true, 'list' => false],
        'remind_before_days' => ['type' => 'integer', 'required' => true, 'list' => false],
        'auto_create' => ['type' => 'select', 'options' => ['draft', 'payable'], 'required' => true, 'default' => 'draft'],
        'payment_account_id' => ['type' => 'relation', 'model' => 'Account', 'table' => 'accounts', 'label' => 'name_bn', 'list' => false],
        'active' => ['type' => 'boolean', 'default' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'নিয়মিত খরচ ও বিল',
            'singular' => 'বিল',
            'fields' => [
                'name' => 'বিলের নাম',
                'bill_kind' => 'ধরন',
                'expense_account_id' => 'খাত',
                'party_id' => 'কাকে দিতে হয়',
                'frequency' => 'কত দিন পর পর',
                'interval_days' => 'কত দিন পর পর (দিন)',
                'day_of_month' => 'মাসের কত তারিখে',
                'month_of_year' => 'কোন মাসে',
                'starts_on' => 'শুরু',
                'ends_on' => 'শেষ',
                'amount_kind' => 'অঙ্ক',
                'amount' => 'টাকা',
                'estimated_amount' => 'আনুমানিক',
                'due_after_days' => 'কত দিনের মধ্যে দিতে হয়',
                'remind_before_days' => 'কত দিন আগে মনে করাবে',
                'auto_create' => 'নিজে থেকে কী হবে',
                'payment_account_id' => 'সাধারণত কোথা থেকে দেন',
                'active' => 'চালু',
            ],
            'options' => [
                'bill_kind' => ['rent' => 'ভাড়া', 'electricity' => 'বিদ্যুৎ', 'gas' => 'গ্যাস', 'water' => 'পানি', 'internet' => 'ইন্টারনেট', 'mobile' => 'মোবাইল', 'service_charge' => 'সার্ভিস চার্জ', 'school' => 'স্কুলের বেতন', 'instalment' => 'কিস্তি', 'card' => 'কার্ডের বিল', 'other' => 'অন্যান্য'],
                'frequency' => ['monthly' => 'মাসে একবার', 'quarterly' => 'তিন মাসে একবার', 'yearly' => 'বছরে একবার', 'every_n_days' => 'নির্দিষ্ট দিন পর পর'],
                'amount_kind' => ['fixed' => 'প্রতিবার একই', 'variable' => 'প্রতিবার বদলায়'],
                'auto_create' => ['draft' => 'খরচের খসড়া', 'payable' => 'পাওনাদারের কাছে দেনা'],
            ],
        ],
        'en' => [
            'title' => 'Recurring bills',
            'singular' => 'Bill',
            'fields' => [
                'name' => 'Bill name',
                'bill_kind' => 'Kind',
                'expense_account_id' => 'Expense heading',
                'party_id' => 'Paid to',
                'frequency' => 'How often',
                'interval_days' => 'Every N days',
                'day_of_month' => 'Day of month',
                'month_of_year' => 'Month',
                'starts_on' => 'Starts',
                'ends_on' => 'Ends',
                'amount_kind' => 'Amount',
                'amount' => 'Amount',
                'estimated_amount' => 'Estimate',
                'due_after_days' => 'Due within (days)',
                'remind_before_days' => 'Remind before (days)',
                'auto_create' => 'What to make',
                'payment_account_id' => 'Usually paid from',
                'active' => 'Active',
            ],
            'options' => [
                'bill_kind' => ['rent' => 'Rent', 'electricity' => 'Electricity', 'gas' => 'Gas', 'water' => 'Water', 'internet' => 'Internet', 'mobile' => 'Mobile', 'service_charge' => 'Service charge', 'school' => 'School fee', 'instalment' => 'Instalment', 'card' => 'Card bill', 'other' => 'Other'],
                'frequency' => ['monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'yearly' => 'Yearly', 'every_n_days' => 'Every N days'],
                'amount_kind' => ['fixed' => 'Same each time', 'variable' => 'Changes each time'],
                'auto_create' => ['draft' => 'Expense draft', 'payable' => 'Payable to the party'],
            ],
        ],
    ],
    'examples' => [
        ['name' => 'দোকান ভাড়া', 'bill_kind' => 'rent', 'frequency' => 'monthly', 'day_of_month' => '5', 'starts_on' => '2027-01-01', 'amount_kind' => 'fixed', 'amount' => '15000', 'due_after_days' => '7', 'remind_before_days' => '3', 'auto_create' => 'draft'],
        ['name' => 'বিদ্যুৎ বিল', 'bill_kind' => 'electricity', 'frequency' => 'monthly', 'day_of_month' => '10', 'starts_on' => '2027-01-01', 'amount_kind' => 'variable', 'estimated_amount' => '2500', 'due_after_days' => '10', 'remind_before_days' => '3', 'auto_create' => 'draft'],
    ],

    'menu' => false, // PanelMenu links "নিয়মিত খরচ ও বিল" in the accounts group (reported to the lead)
];
