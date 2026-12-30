<?php

/*
 * M70.03, M71.03, M72.03 Wages of a small factory, a furniture workshop and a
 * brick kiln in the list of reports. Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 42).
 */

$one = fn (string $area, string $route, string $bn, string $en, int $sort) => [
    'module' => $area, 'key' => $area.'.wages',
    'label_bn' => $bn, 'label_en' => $en,
    'description_bn' => 'মানুষ, জিনিস, কাজ ও মাস ধরে কত মজুরি: পিস হিসাবে, চুক্তিতে আর দিন হিসাবে।',
    'description_en' => 'By person, product, step and month: wages by the piece, for agreed sums and by the day.',
    'kind' => 'report', 'scope' => 'business', 'group' => 'money',
    'permission' => $area.'.wage.view', 'money_permission' => $area.'.wage.view',
    'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
    'route_web' => $route, 'requires_modules' => [$area], 'offline' => 'none', 'sort' => $sort,
];

return [
    'module' => 'commerce.factory',
    'reports' => [
        $one('commerce.factory', 'panel.factory_wages.report', 'কারখানার মজুরি', 'Wages of the factory', 70),
        $one('commerce.furniture', 'panel.furniture_wages.report', 'কারিগরের মজুরি', 'Wages of the makers', 71),
        $one('commerce.brick', 'panel.brick_wages.report', 'ভাটার মজুরি', 'Wages of the kiln', 72),
        // Batch 47 (M84.04).
        ['description_bn' => 'মানুষ ও মাস ধরে কত মজুরি ও কমিশন: কাজ ধরে আর দিন হিসাবে।', 'description_en' => 'By person and month: commission and agreed sums, and wages by the day.'] + $one('service.garage', 'panel.garage_wages.report', 'মেকানিকের মজুরি ও কমিশন', 'Wages and commission of mechanics', 73),
    ],
    'cards' => [],
];
