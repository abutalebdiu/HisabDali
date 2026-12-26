<?php

/*
 * M59.05 Cost and profit of cattle fattening in the list of reports. Read by App\Modules\Reports\Support\ReportRegistry with every
 * other module's reports.php. Added by hand (batch 36).
 */

return [
    'module' => 'agri.livestock',
    'reports' => [
        [
            'key' => 'agri.livestock.fat_profit',
            'label_bn' => 'মোটাতাজাকরণের লাভ-খরচ', 'label_en' => 'Cost and profit of fattening',
            'description_bn' => 'প্রতিটা পশু কত দামে কেনা, পালতে কত গেল, কত বিক্রি, কত থাকল। ব্যাচ ধরে পাশাপাশি।',
            'description_en' => 'What each animal was bought for, what it cost to keep, what it was sold for and what is left, side by side by lot.',
            'route_web' => 'panel.fat_profit.index', 'sort' => 81,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['agri.livestock'], 'business_types' => ['cattle'],
            'permission' => 'agri.livestock.profit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
        ],
    ],
    'cards' => [],
];
