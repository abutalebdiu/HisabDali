<?php

/*
 * M23.02 Registry declarations of the core reports (module core.report).
 * Added by hand. Read by App\Modules\Reports\Support\ReportRegistry together
 * with every other module's reports.php (the Reports module declares the
 * dashboard cards under the same module key).
 *
 * Keys start with the declaring module (BR-M23.06-02), so the dues, trial
 * balance and account statement reports that the SRS keys under core.ledger
 * (RPT-04, RPT-06, RPT-07) are declared here as core.report.* with their
 * SRS doc_id; core.report.dues is the Reports module's dues card, hence
 * core.report.dues_ageing.
 *
 * Money: Part 6a §6.2 names core.ledger.ledger.view as the money key of the
 * sales and stock reports; the expense report shows only expense amounts
 * (no money key). Export: core.report.report.export (sales, expense, stock),
 * core.ledger.dues.export (dues), core.ledger.ledger.export (trial balance,
 * account statement).
 */

return [
    'module' => 'core.report',
    'reports' => [
        [
            'key' => 'core.report.sales', 'doc_id' => 'RPT-08',
            'label_bn' => 'বিক্রির রিপোর্ট', 'label_en' => 'Sales report',
            'description_bn' => 'কত বিক্রি, কত টাকা পেলেন, কত বাকি আর কত লাভ — রশিদ, পণ্য, ক্রেতা বা দিন ধরে।',
            'description_en' => 'Sales, money received, dues and margin by bill, item, buyer or day.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade',
            'permission' => 'core.report.sales.view', 'money_permission' => 'core.ledger.ledger.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'requires_modules' => ['core.sales'],
            'route_web' => 'panel.reports.sales', 'api' => '/businesses/{b}/reports/sales',
            'offline' => 'local', 'sort' => 10,
        ],
        [
            'key' => 'core.report.expense', 'doc_id' => 'RPT-09',
            'label_bn' => 'খরচের রিপোর্ট', 'label_en' => 'Expense report',
            'description_bn' => 'কোন খাতে, কোন চক্রে বা কোন জমিতে কত খরচ হলো।',
            'description_en' => 'Expenses by heading, cycle, land or machine, party or month.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'core.report.expense.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.reports.expense', 'api' => '/businesses/{b}/reports/expense',
            'offline' => 'local', 'sort' => 20,
        ],
        [
            'key' => 'core.report.stock', 'doc_id' => 'RPT-10',
            'label_bn' => 'মজুদের রিপোর্ট', 'label_en' => 'Stock report',
            'description_bn' => 'কোন দিনে কোন পণ্য কত আছে, তার দাম, আর সময়ের মধ্যে কী এলো কী গেলো।',
            'description_en' => 'Stock on a date with its value, and what came in and went out in a period.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade',
            'permission' => 'core.report.stock.view', 'money_permission' => 'core.ledger.ledger.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'requires_modules' => ['core.inventory'],
            'route_web' => 'panel.reports.stock', 'api' => '/businesses/{b}/reports/stock',
            'offline' => 'local', 'sort' => 30,
        ],
        [
            'key' => 'core.report.dues_ageing', 'doc_id' => 'RPT-04',
            'label_bn' => 'পাবো ও দেবো, কত দিনের', 'label_en' => 'Receivables and payables by age',
            'description_bn' => 'কোন পক্ষের কাছে কত পাবো বা কত দেবো, আর বাকি কত দিনের পুরনো।',
            'description_en' => 'What each party owes you or you owe them, and how old the due is.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'parties',
            'permission' => 'core.ledger.dues.view', 'money_permission' => null,
            'export_permission' => 'core.ledger.dues.export', 'formats' => ['pdf', 'csv'],
            'route_web' => 'panel.reports.dues', 'api' => '/businesses/{b}/reports/dues',
            'offline' => 'local', 'sort' => 10,
        ],
        [
            'key' => 'core.report.trial_balance', 'doc_id' => 'RPT-06',
            'label_bn' => 'রেওয়ামিল', 'label_en' => 'Trial balance',
            'description_bn' => 'কোনো দিনে প্রতিটি খাতের ডেবিট ও ক্রেডিট ব্যালান্স, আর মোট মিলেছে কি না।',
            'description_en' => 'Each account\'s debit or credit balance on a date, and whether the totals agree.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'core.ledger.ledger.view', 'money_permission' => null,
            'export_permission' => 'core.ledger.ledger.export', 'formats' => ['pdf', 'xlsx'],
            'route_web' => 'panel.reports.trial_balance', 'api' => '/businesses/{b}/reports/trial-balance',
            'offline' => 'local', 'sort' => 50,
        ],
        [
            'key' => 'core.report.account_statement', 'doc_id' => 'RPT-07',
            'label_bn' => 'খাতের হিসাব বিবরণী', 'label_en' => 'Account statement',
            'description_bn' => 'একটি খাতে সময়ের মধ্যে প্রতিটি লেনদেন, শুরুর ও শেষের ব্যালান্সসহ।',
            'description_en' => 'Every entry in one account over a period, with opening and closing balance.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'core.ledger.ledger.view', 'money_permission' => null,
            'export_permission' => 'core.ledger.ledger.export', 'formats' => ['pdf', 'xlsx'],
            'route_web' => 'panel.reports.account_statement', 'api' => '/businesses/{b}/reports/account-statement',
            'offline' => 'local', 'sort' => 60,
        ],
    ],
];
