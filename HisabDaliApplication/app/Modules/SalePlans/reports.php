<?php

/*
 * M63.05 Sold by instalments, in the list of reports (module key
 * commerce.phone_shop). Read by App\Modules\Reports\Support\ReportRegistry.
 * Added by hand (batch 38).
 */

return [
    'module' => 'commerce.phone_shop',
    'reports' => [
        [
            'key' => 'commerce.phone_shop.sale_plans',
            'label_bn' => 'কিস্তিতে বিক্রি: আদায় ও বাকি', 'label_en' => 'Instalment sales: taken and open',
            'description_bn' => 'বিক্রি, গ্রাহক বা মাস ধরে কত বিক্রি, কত পাওয়া গেছে, কত বাকি আর কত দেরি।', 'description_en' => 'By sale, customer or month: sold, taken, open and late.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'commerce.phone_shop.plan.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.sale_plans.report', 'requires_modules' => ['commerce.phone_shop'], 'offline' => 'none', 'sort' => 67,
        ],
    ],
    'cards' => [],
];
