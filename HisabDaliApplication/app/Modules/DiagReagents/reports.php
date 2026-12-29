<?php

/*
 * M77.04 Reagents and kits used in the list of reports (module key health.diagnostic). Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 45).
 */

return [
    'module' => 'health.diagnostic',
    'reports' => [
        [
            'key' => 'health.diagnostic.reagents',
            'label_bn' => 'রিএজেন্ট ও কিটের ব্যবহার', 'label_en' => 'Reagents and kits used',
            'description_bn' => 'কোন জিনিস কত লেগেছে, আর মাস ও টেস্ট ধরে খরচ।',
            'description_en' => 'How much of what was used, and the cost by month and by test.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade',
            'permission' => 'health.diagnostic.reagent.view', 'money_permission' => 'health.diagnostic.income.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.diag_reagents.report', 'requires_modules' => ['health.diagnostic'], 'business_types' => ['diagnostic'], 'offline' => 'none', 'sort' => 177,
        ],
    ],
    'cards' => [],
];
