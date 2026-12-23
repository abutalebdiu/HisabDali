<?php

/*
 * M33.05 Assets with their cost, depreciation and value in the books, in the list of reports (module key core.asset).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 25).
 */

$common = [
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['core.asset'],
    'permission' => 'core.asset.depreciation.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
    'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none', 'route_web' => 'panel.depreciation.index',
];

return [
    'module' => 'core.asset',
    'reports' => [
        [
            'key' => 'core.asset.depreciation.register',
            'label_bn' => 'সম্পদের দাম ও অবচয়', 'label_en' => 'Cost and depreciation of assets',
            'description_bn' => 'প্রতিটি সম্পদের কেনার দাম, এ বছরের অবচয়, এ পর্যন্ত মোট অবচয় আর খাতায় এখনকার দাম।',
            'description_en' => 'The cost of each asset, its depreciation of the year and so far, and its value in the books.',
            'sort' => 80,
        ] + $common,
    ],
    'cards' => [],
];
