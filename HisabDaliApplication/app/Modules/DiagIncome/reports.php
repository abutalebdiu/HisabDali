<?php

use App\Modules\DiagIncome\Support\DiagCard;

/* M77.02 Income of a diagnostic centre in the list of reports, and the card of the first page. Read by App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 45). */
return [
    'module' => 'health.diagnostic',
    'reports' => [[
        'module' => 'health.diagnostic', 'key' => 'health.diagnostic.income', 'label_bn' => 'দিনের আয়', 'label_en' => 'Income of the day', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
        'description_bn' => 'কতটি বিল ও টেস্ট হলো, কত টাকা এল, কত বাকি, খরচ কত আর কত থাকল। মাস বাছলে দিন ধরে দেখা যায়।', 'description_en' => 'Bills, tests, money that came in, what is owed, costs and what is left. Choose a month to see it by day.',
        'permission' => 'health.diagnostic.income.view', 'money_permission' => 'health.diagnostic.income.view', 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx'], 'route_web' => 'panel.diag_income.index',
        'requires_modules' => ['health.diagnostic'], 'business_types' => ['diagnostic'], 'offline' => 'none', 'sort' => 63,
    ]],
    'cards' => [[
        'module' => 'health.diagnostic', 'key' => 'health.diagnostic.day_card', 'label_bn' => 'আজকের সেন্টার', 'label_en' => 'The centre today', 'permission' => 'health.diagnostic.bill.view', 'money_permission' => 'health.diagnostic.bill.view', 'requires_modules' => ['health.diagnostic'],
        'widget' => 'amount_rows', 'period_aware' => false, 'max_rows' => 5, 'empty' => 'hide', 'offline' => 'last_copy', 'route_web' => 'panel.diag_bills.index', 'sort' => 1, 'provider' => DiagCard::class,
    ]],
];
