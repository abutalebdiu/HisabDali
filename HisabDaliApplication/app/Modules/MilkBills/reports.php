<?php

/*
 * M58.05 The bills of milk customers in the list of reports. Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's
 * reports.php. Added by hand (batch 36).
 */

return [
    'module' => 'agri.livestock',
    'reports' => [
        [
            'key' => 'agri.livestock.milk_bills', 'kind' => 'report', 'scope' => 'business', 'group' => 'farm',
            'label_bn' => 'মাসের দুধের বিল', 'label_en' => 'Milk bills of a month',
            'description_bn' => 'কোন গ্রাহকের কত লিটার, কত টাকার বিল, কত পাওয়া গেছে আর কত বাকি।',
            'description_en' => 'Litres and the bill of each customer, what was paid and what is still owed.',
            'permission' => 'agri.livestock.milk.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            // Only a dairy farm has the page.
            'requires_modules' => ['agri.livestock'], 'business_types' => ['dairy'], 'offline' => 'none', 'route_web' => 'panel.milk_bills.index', 'sort' => 77,
        ],
    ],
    'cards' => [],
];
