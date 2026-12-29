<?php

/*
 * M67.05 Wages of the makers of a bakery in the list of reports (module key
 * commerce.bakery). Read by App\Modules\Reports\Support\ReportRegistry.
 * Added by hand (batch 40).
 */

return [
    'module' => 'commerce.bakery',
    'reports' => [
        [
            'key' => 'commerce.bakery.wages',
            'label_bn' => 'কারিগরের মজুরি', 'label_en' => 'Wages of makers',
            'description_bn' => 'মাস, জিনিস ও কারিগর ধরে কত দফা বানানো হলো আর কত মজুরি।',
            'description_en' => 'By month, good and maker: batches made and the wages.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'commerce.bakery.wage.view', 'money_permission' => 'commerce.bakery.wage.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.baker_wages.report', 'requires_modules' => ['commerce.bakery'], 'offline' => 'none', 'sort' => 67,
        ],
    ],
    'cards' => [],
];
