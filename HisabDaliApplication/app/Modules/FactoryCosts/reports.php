<?php

/* M70.04 Cost by product in the list of reports. Read by App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 42). */

return [
    'module' => 'commerce.factory',
    'reports' => [
        ['key' => 'commerce.factory.product_costs', 'label_bn' => 'পণ্য ধরে খরচ', 'label_en' => 'Cost by product',
            'description_bn' => 'কাঁচামাল, মজুরি আর অন্য খরচ মিলিয়ে কোন পণ্যের এক পিসে কত পড়ল।', 'description_en' => 'What one piece of each product costs with materials, wages and other costs.',
            'route_web' => 'panel.factory_costs.index', 'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['commerce.factory'], 'business_types' => ['factory'], 'permission' => 'commerce.factory.cost.view', 'money_permission' => 'commerce.factory.cost.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none', 'sort' => 104],
    ],
    'cards' => [],
];
