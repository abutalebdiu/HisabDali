<?php

/*
 * M59.02 Costs of cattle fattening in the list of reports. Read by App\Modules\Reports\Support\ReportRegistry with every
 * other module's reports.php. Added by hand (batch 36).
 */

return [
    'module' => 'agri.livestock',
    'reports' => [
        [
            'key' => 'agri.livestock.fat_costs',
            'label_bn' => 'মোটাতাজাকরণের খরচ', 'label_en' => 'Costs of fattening',
            'description_bn' => 'কোন পশু ও কোন ব্যাচের খাবার, চিকিৎসা, শ্রম ও অন্য কাজে কত গেল।',
            'description_en' => 'What the feed, treatment, labour and the rest cost for each animal and each lot.',
            'route_web' => 'panel.fat_costs.index', 'sort' => 80,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['agri.livestock'], 'business_types' => ['cattle'],
            'permission' => 'agri.livestock.profit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
        ],
    ],
    'cards' => [],
];
