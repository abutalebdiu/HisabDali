<?php

/*
 * M59.03 Weights of a fattening farm by month in the list of reports. Read by App\Modules\Reports\Support\ReportRegistry with
 * every other module's reports.php. Added by hand (batch 36).
 */

return [
    'module' => 'agri.livestock',
    'reports' => [
        [
            'key' => 'agri.livestock.fat_weights',
            'label_bn' => 'মাসে মাসে ওজন', 'label_en' => 'Weights by month',
            'description_bn' => 'কোন পশুর কোন মাসে ওজন কত, আসার পর মোট কত বেড়েছে, দিনে কত।',
            'description_en' => 'The weight of each animal by month, what it has grown since it came, and how much a day.',
            'route_web' => 'panel.fat_weights.months', 'sort' => 78,
            'kind' => 'report', 'scope' => 'business', 'group' => 'farm', 'requires_modules' => ['agri.livestock'], 'business_types' => ['cattle'],
            'permission' => 'agri.livestock.unit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx'], 'offline' => 'none',
        ],
    ],
    'cards' => [],
];
