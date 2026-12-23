<?php

/*
 * M45.02 Costs of the sites in the list of reports (module key service.contractor). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 28).
 */

return [
    'module' => 'service.contractor',
    'reports' => [
        [
            'key' => 'service.contractor.costs',
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['service.contractor'],
            'permission' => 'service.contractor.cost.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
            'label_bn' => 'সাইটের খরচ', 'label_en' => 'Costs of sites',
            'description_bn' => 'কোন প্রকল্পে মালামাল, মজুরি, যন্ত্র আর অন্যান্য খাতে কত খরচ হলো।',
            'description_en' => 'What materials, wages, machines and other things cost on each project.',
            'route_web' => 'panel.con_costs.index', 'sort' => 110,
        ],
    ],
    'cards' => [],
];
