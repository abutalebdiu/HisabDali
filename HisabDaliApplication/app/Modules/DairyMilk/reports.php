<?php

/*
 * M58.02 The milk of a month in the list of reports. Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's
 * reports.php. Added by hand (batch 35).
 */

return [
    'module' => 'agri.livestock',
    'reports' => [
        [
            'key' => 'agri.livestock.milk', 'kind' => 'report', 'scope' => 'business', 'group' => 'farm',
            'label_bn' => 'মাসের দুধ', 'label_en' => 'Milk of a month',
            'description_bn' => 'কোন গাভী কোন দিন কত লিটার দুধ দিয়েছে, দিনে গড়, আর দুধ কোথায় গেল।',
            'description_en' => 'Litres of each cow by day, the average, and where the milk went.',
            'permission' => 'agri.livestock.unit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx'],
            // Only a dairy farm has the page.
            'requires_modules' => ['agri.livestock'], 'business_types' => ['dairy'], 'offline' => 'none', 'route_web' => 'panel.dairy_milk.month', 'sort' => 76,
        ],
    ],
    'cards' => [
        [
            'key' => 'agri.livestock.milk_today', 'label_bn' => 'আজকের দুধ', 'label_en' => 'Milk of today', 'kind' => 'card', 'scope' => 'business', 'requires_modules' => ['agri.livestock'], 'business_types' => ['dairy'], 'permission' => 'agri.livestock.unit.view', 'money_permission' => null,
            'widget' => 'totals', 'period_aware' => false, 'max_rows' => 3, 'empty' => 'hide', 'offline' => 'last_copy', 'route_web' => 'panel.dairy_milk.index', 'provider' => \App\Modules\DairyMilk\Support\Cards\MilkTodayCard::class, 'sort' => 5,
        ],
    ],
];
