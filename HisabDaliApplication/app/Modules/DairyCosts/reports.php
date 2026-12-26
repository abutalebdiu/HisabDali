<?php

/*
 * M58.04 Costs of a dairy farm by cow in the list of reports. Read by App\Modules\Reports\Support\ReportRegistry with every
 * other module's reports.php. Added by hand (batch 35).
 */

return [
    'module' => 'agri.livestock',
    'reports' => [
        [
            'key' => 'agri.livestock.dairy_costs',
            'label_bn' => 'গরু ধরে খরচ', 'label_en' => 'Costs by cow',
            'description_bn' => 'কোন গরুর খাবার, চিকিৎসা ও প্রজননে কত গেল, আর কোনটা পুরো খামারের খরচ।',
            'description_en' => 'What the feed, treatment and breeding of each cow cost, and what was spent on the farm as a whole.',
            'route_web' => 'panel.dairy_costs.index', 'sort' => 77,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['agri.livestock'], 'business_types' => ['dairy'],
            'permission' => 'agri.livestock.profit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
        ],
    ],
    'cards' => [],
];
