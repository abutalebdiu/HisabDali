<?php

/* M72.04 Bricks sold by class, month and buyer, in the list of reports. Read by App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 43). */

return [
    'module' => 'commerce.brick',
    'reports' => [
        ['key' => 'commerce.brick.sales', 'label_bn' => 'শ্রেণি, মাস ও ক্রেতা ধরে ইট বিক্রি', 'label_en' => 'Bricks sold by class, month and buyer',
            'description_bn' => 'কোন শ্রেণির কত ইট গেল, মোট টাকা, হাজারে গড় দর, আর কার কাছে এখন কত বাকি।', 'description_en' => 'How many bricks of each class went, the sum, the average rate for a thousand, and who owes how much now.',
            'route_web' => 'panel.brick_sales.report', 'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['commerce.brick', 'core.sales'], 'business_types' => ['brick'], 'permission' => 'core.sales.sale.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx'], 'offline' => 'none', 'sort' => 111],
    ],
    'cards' => [],
];
