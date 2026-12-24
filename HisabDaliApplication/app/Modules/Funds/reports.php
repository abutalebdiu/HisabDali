<?php

/*
 * M48.05 The accounts by fund in the list of reports (module key
 * community.mosque; that of a building stands in FlatCosts/reports.php). Read by App\Modules\Reports\Support\ReportRegistry with
 * every other module's reports.php. Added by hand (batch 30).
 */

return [
    'module' => 'community.mosque',
    'reports' => [
        [
            'key' => 'community.mosque.funds',
            'label_bn' => 'ফান্ডের হিসাব', 'label_en' => 'Accounts by fund',
            'description_bn' => 'কোন ফান্ডে শুরুতে কত ছিল, কোন খাতে কত এল আর গেল, এক ফান্ড থেকে আরেকটায় কত সরানো হলো, এখন কত আছে।',
            'description_en' => 'What every fund had, what came in and went out by heading, what was moved between funds, and what is left.',
            'route_web' => 'panel.funds.report', 'sort' => 86,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'permission' => 'community.mosque.fund.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'requires_modules' => ['community.mosque'], 'offline' => 'none',
        ],
    ],
];
