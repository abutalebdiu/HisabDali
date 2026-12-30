<?php

/*
 * M82.04 The market of a restaurant in the list of reports (module key service.restaurant). Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 46).
 */

return [
    'module' => 'service.restaurant',
    'reports' => [
        [
            'key' => 'service.restaurant.market',
            'label_bn' => 'বাজারের হিসাব', 'label_en' => 'Market buying',
            'description_bn' => 'কোন দিন কত টাকার বাজার, কোন জিনিস কত কেনা হলো, আর সপ্তাহে সপ্তাহে দাম কত ছিল।',
            'description_en' => 'What was spent at the market each day, how much of each thing was bought, and what it did cost week by week.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'business_types' => ['restaurant'],
            'permission' => 'service.restaurant.market.view', 'money_permission' => 'service.restaurant.market.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.rest_market.report', 'requires_modules' => ['service.restaurant'], 'offline' => 'none', 'sort' => 131,
        ],
    ],
    'cards' => [],
];
