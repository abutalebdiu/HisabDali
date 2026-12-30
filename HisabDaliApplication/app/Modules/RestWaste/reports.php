<?php

/*
 * M82.04 Wasted food of a restaurant in the list of reports (module key service.restaurant). Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 46).
 */

return [
    'module' => 'service.restaurant',
    'reports' => [
        [
            'key' => 'service.restaurant.waste',
            'label_bn' => 'নষ্ট খাবারের হিসাব', 'label_en' => 'Wasted food',
            'description_bn' => 'কোন দিন কী নষ্ট হলো, কোন খাবার বারবার নষ্ট হয়, আর কেন। কর্মীদের খাবার আলাদা।',
            'description_en' => 'What was wasted each day, which dish is thrown away often, and why. Food of the staff stands apart.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'business_types' => ['restaurant'],
            'permission' => 'service.restaurant.market.view', 'money_permission' => 'service.restaurant.recipe.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.rest_waste.report', 'requires_modules' => ['service.restaurant'], 'offline' => 'none', 'sort' => 132,
        ],
    ],
    'cards' => [],
];
