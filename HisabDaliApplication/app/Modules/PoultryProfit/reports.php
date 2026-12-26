<?php

/*
 * M57.05 Cost and profit of flocks in the list of reports.
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 35).
 */

return [
    'module' => 'agri.livestock',
    'reports' => [
        [
            'key' => 'agri.livestock.poultry_profit',
            'label_bn' => 'মুরগির ব্যাচের লাভ-খরচ', 'label_en' => 'Cost and profit of flocks',
            'description_bn' => 'কোন ব্যাচে বাচ্চা, খাবার, ওষুধ ও অন্য খরচ কত, কত বিক্রি, কত থাকল। পাশাপাশি মিলিয়ে দেখা যায়।',
            'description_en' => 'What chicks, feed, medicine and the rest cost in each flock, what was sold, and what is left, side by side.',
            'route_web' => 'panel.poultry_profit.index', 'sort' => 79,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['agri.livestock'], 'business_types' => ['poultry'],
            'permission' => 'agri.livestock.profit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
        ],
    ],
    'cards' => [],
];
