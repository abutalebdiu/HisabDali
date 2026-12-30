<?php

/*
 * M85.03 Feed, medicine, lime, deaths and weights of a fish farm in the list of reports. Read by App\Modules\Reports\Support\ReportRegistry
 * with every other module's reports.php. Only for a business of type fish. Added by hand (batch 47).
 */

return [
    'module' => 'agri.livestock',
    'reports' => [
        ['key' => 'agri.livestock.fish_days', 'label_bn' => 'পুকুরের খাবার ও কাজের হিসাব', 'label_en' => 'Feed and work of the ponds', 'description_bn' => 'কোন পুকুরে কত খাবার, ঔষধ, চুন ও সার গেছে, কত মাছ মারা গেছে, শেষ নমুনা ওজন।', 'description_en' => 'Feed, medicine, lime and fertilizer by pond, deaths and the last sample weight.',
            'route_web' => 'panel.fish_daily.report', 'sort' => 76, 'group' => 'farm', 'kind' => 'report', 'scope' => 'business', 'requires_modules' => ['agri.livestock'], 'business_types' => ['fish'], 'permission' => 'agri.livestock.unit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx'], 'offline' => 'none'],
    ],
    'cards' => [],
];
