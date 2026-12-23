<?php

/*
 * M23.07 The monthly budget in the list of reports and on the dashboard
 * (module key core.report). Read by App\Modules\Reports\Support\ReportRegistry
 * with every other module's reports.php. Added by hand (batch 23).
 */

use App\Modules\Budgets\Support\Cards\BudgetCard;

return [
    'module' => 'core.report',
    'reports' => [
        [
            'key' => 'core.report.budget',
            'label_bn' => 'মাসের বাজেট ও খরচ', 'label_en' => 'Monthly budget and spending',
            'description_bn' => 'কোন খাতে কত খরচ করবেন ঠিক করেছিলেন, কত হয়েছে, আর কত বাকি।',
            'description_en' => 'What you meant to spend on each heading, what was spent, and what is left.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'core.report.budget.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.budgets.index', 'offline' => 'none', 'sort' => 25,
        ],
    ],
    'cards' => [
        [
            'key' => 'core.report.budget_card', 'label_bn' => 'এই মাসের বাজেট', 'label_en' => 'Budget of this month',
            'permission' => 'core.report.budget.view', 'money_permission' => null,
            'widget' => 'amount_rows', 'period_aware' => false, 'max_rows' => 5, 'empty' => 'hide', 'offline' => 'last_copy',
            'route_web' => 'panel.budgets.index', 'sort' => 25, 'provider' => BudgetCard::class,
        ],
    ],
];
