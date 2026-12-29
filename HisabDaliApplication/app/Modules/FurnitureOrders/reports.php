<?php

/*
 * M71.01, M71.04 Orders for furniture and selling them by instalments in the list of reports (module key
 * commerce.furniture); prices only for who sees the money of an order. Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 42).
 */

return [
    'module' => 'commerce.furniture',
    'reports' => [
        [
            'key' => 'commerce.furniture.orders',
            'label_bn' => 'ফার্নিচারের অর্ডার: দাম, পাওয়া টাকা ও বাকি', 'label_en' => 'Orders for furniture: price, received and owed',
            'description_bn' => 'মাস ধরে ও কী বানাতে দেওয়া হয়েছে তা ধরে কয়টা অর্ডার, কত টাকার, কত পাওয়া গেছে আর কত বাকি।',
            'description_en' => 'By month and by what was ordered: orders, what they are worth, what was received and what is owed.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'commerce.furniture.order.view', 'money_permission' => 'commerce.furniture.money.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.furniture_orders.report', 'requires_modules' => ['commerce.furniture'], 'offline' => 'none', 'sort' => 71,
        ],
        [
            // M71.04 The page is that of SalePlans.
            'key' => 'commerce.furniture.sale_plans',
            'label_bn' => 'কিস্তিতে বিক্রি: আদায় ও বাকি', 'label_en' => 'Instalment sales: taken and open',
            'description_bn' => 'বিক্রি, গ্রাহক বা মাস ধরে কত বিক্রি, কত পাওয়া গেছে, কত বাকি আর কত দেরি।', 'description_en' => 'By sale, customer or month: sold, taken, open and late.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'commerce.furniture.plan.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.sale_plans.figures', 'requires_modules' => ['commerce.furniture'], 'offline' => 'none', 'sort' => 72,
        ],
    ],
    'cards' => [],
];
