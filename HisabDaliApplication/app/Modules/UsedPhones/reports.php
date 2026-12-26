<?php

/*
 * M63.04 Used phones sold and earned, in the list of reports (module key
 * commerce.phone_shop). Read by App\Modules\Reports\Support\ReportRegistry.
 * Added by hand (batch 38).
 */

return [
    'module' => 'commerce.phone_shop',
    'reports' => [
        [
            'key' => 'commerce.phone_shop.used_phones',
            'label_bn' => 'পুরোনো ফোনের বিক্রি ও লাভ', 'label_en' => 'Sales and profit of used phones',
            'description_bn' => 'মাস বা ফোন ধরে কয়টা বিক্রি, কেনা দাম, ফোনে খরচ আর লাভ।', 'description_en' => 'By month or phone: how many were sold, what they cost, what was put into them and the profit.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade',
            'permission' => 'commerce.phone_shop.used.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.used_phones.report', 'requires_modules' => ['commerce.phone_shop'], 'offline' => 'none', 'sort' => 92,
        ],
    ],
    'cards' => [],
];
