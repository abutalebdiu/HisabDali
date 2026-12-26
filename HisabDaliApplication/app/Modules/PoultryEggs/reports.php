<?php

/*
 * M57.04 Eggs by day of a poultry farm in the list of reports.
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 35).
 */

return [
    'module' => 'agri.livestock',
    'reports' => [
        [
            'key' => 'agri.livestock.poultry_eggs',
            'label_bn' => 'দিনে দিনে ডিম', 'label_en' => 'Eggs by day',
            'description_bn' => 'কোন ব্যাচে কোন দিন কত ডিম উঠল, কয়টা ভাঙল, ১০০ মুরগিতে কয়টা।',
            'description_en' => 'How many eggs each flock gave on each day, how many were broken, and eggs of 100 hens.',
            'route_web' => 'panel.poultry_eggs.days', 'sort' => 78,
            'kind' => 'report', 'scope' => 'business', 'group' => 'farm', 'requires_modules' => ['agri.livestock'], 'business_types' => ['poultry'],
            'permission' => 'agri.livestock.unit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
        ],
    ],
    'cards' => [],
];
