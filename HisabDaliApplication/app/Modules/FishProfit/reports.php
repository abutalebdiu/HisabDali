<?php

/*
 * M85.06 Cost and profit by culture cycle in the list of reports.
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 48).
 */

return [
    'module' => 'agri.livestock',
    'reports' => [
        [
            'key' => 'agri.livestock.fish_profit',
            'label_bn' => 'মাছের চক্র ধরে লাভ-খরচ', 'label_en' => 'Cost and profit by fish cycle',
            'description_bn' => 'কোন চক্রে পোনা, খাবার, ঔষধ ও অন্য খরচ কত, খাবার থেকে কত মাছ, এক কেজিতে খরচ ও থাকল কত। পাশাপাশি মিলিয়ে দেখা যায়।',
            'description_en' => 'Costs of each cycle, feed for a kilo of growth, cost and profit of a kilo, side by side.',
            'route_web' => 'panel.fish_profit.index', 'sort' => 81,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['agri.livestock'], 'business_types' => ['fish'],
            'permission' => 'agri.livestock.profit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
        ],
    ],
    'cards' => [],
];
