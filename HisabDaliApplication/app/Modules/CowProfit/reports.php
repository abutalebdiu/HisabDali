<?php

/*
 * M58.06 Profit by cow in the list of reports. Read by App\Modules\Reports\Support\ReportRegistry with every
 * other module's reports.php. Added by hand (batch 36).
 */

return [
    'module' => 'agri.livestock',
    'reports' => [
        [
            'key' => 'agri.livestock.cow_profit',
            'label_bn' => 'গাভী ধরে লাভ-ক্ষতি', 'label_en' => 'Profit by cow',
            'description_bn' => 'কোন গাভী কত লিটার দিয়েছে, কত টাকা এনেছে, পেছনে কত গেছে আর কত থাকল।',
            'description_en' => 'How many litres each cow gave, what they brought in, what she cost and what is left.',
            'route_web' => 'panel.cow_profit.index', 'sort' => 78,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['agri.livestock'], 'business_types' => ['dairy'],
            'permission' => 'agri.livestock.profit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
        ],
    ],
    'cards' => [],
];
