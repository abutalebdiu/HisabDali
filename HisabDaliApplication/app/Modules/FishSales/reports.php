<?php

/*
 * M85.04 Fish sold in the list of reports (module key agri.fishery).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 47).
 */

return [
    'module' => 'agri.fishery',
    'reports' => [
        [
            'key' => 'agri.fishery.sales',
            'label_bn' => 'মাছ বিক্রির হিসাব', 'label_en' => 'Fish sold',
            'description_bn' => 'মাস, মাছের জাত, আড়তদার বা পুকুর ধরে কত কেজি, গড় দর, কমিশন, হাতে কত এল।',
            'description_en' => 'By month, kind of fish, arotdar or pond: kilos, average rate, commission and what came.',
            'route_web' => 'panel.fish_sales.report', 'sort' => 82,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['agri.fishery'], 'business_types' => ['fish'],
            'permission' => 'agri.livestock.profit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
        ],
    ],
    'cards' => [],
];
