<?php

/*
 * M55.06 Profit and loss by house in the list of reports (module key home.rent). Read by App\Modules\Reports\Support\ReportRegistry with every
 * other module's reports.php. Added by hand (batch 34).
 */

return [
    'module' => 'home.rent',
    'reports' => [
        [
            'key' => 'home.rent.house_profit',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['home.rent'],
            'permission' => 'home.rent.report.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
            'label_bn' => 'বাড়ি ধরে লাভ-ক্ষতি', 'label_en' => 'Profit and loss by house',
            'description_bn' => 'কোন বাড়ি আর কোন ফ্ল্যাট থেকে কত ভাড়া এল, কত খরচ হলো আর কত থাকল।',
            'description_en' => 'What rent each house and flat brought, what it cost and what is left.',
            'route_web' => 'panel.rent_profit.index', 'sort' => 97,
        ],
    ],
    'cards' => [],
];
