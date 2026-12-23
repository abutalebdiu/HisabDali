<?php

/*
 * M45.06 Profit and loss of a contractor's projects in the list of reports (module key service.contractor). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 28).
 */

return [
    'module' => 'service.contractor',
    'reports' => [
        [
            'key' => 'service.contractor.project_profit',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['service.contractor'],
            'permission' => 'service.contractor.profit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
            'label_bn' => 'প্রকল্পের লাভ-ক্ষতি', 'label_en' => 'Profit and loss of projects',
            'description_bn' => 'কোন কাজে কত বিল হয়েছে, কত খরচ হয়েছে আর কত থাকছে।',
            'description_en' => 'What each project billed, what it cost and what is left.',
            'route_web' => 'panel.con_profit.index', 'sort' => 98,
        ],
    ],
    'cards' => [],
];
