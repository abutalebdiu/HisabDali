<?php

/*
 * M44.05 Profit of groups and packages in the list of reports (module key
 * service.travel). Read by App\Modules\Reports\Support\ReportRegistry with
 * every other module's reports.php. Added by hand (batch 28).
 */

$common = [
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'permission' => 'service.travel.cost.view', 'money_permission' => null,
    'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'requires_modules' => ['service.travel'], 'offline' => 'none',
];

return [
    'module' => 'service.travel',
    'reports' => [
        [
            'key' => 'service.travel.package_profit',
            'label_bn' => 'প্যাকেজ ও গ্রুপের লাভ-ক্ষতি', 'label_en' => 'Profit of packages and groups',
            'description_bn' => 'যাওয়ার দিন ধরে প্রতিটা গ্রুপ বা প্যাকেজের আয়, টিকিট, হোটেল ও অন্য খরচ, আর লাভ।',
            'description_en' => 'Income, tickets, hotels, other costs and profit of each group or package, by day of departure.',
            'route_web' => 'panel.travel_costs.report', 'sort' => 98,
        ] + $common,
        [
            'key' => 'service.travel.group_profit',
            'label_bn' => 'একটা গ্রুপের হিসাব', 'label_en' => 'Account of one group',
            'description_bn' => 'গ্রুপ বেছে নিন: আয়, ধরা খরচ আর আসল খরচ পাশাপাশি, লাভ, আর কত আসা ও দেওয়া বাকি।',
            'description_en' => 'Pick a group: income, planned and real costs side by side, profit, and what is still to come and to pay.',
            'route_web' => 'panel.travel_costs.index', 'sort' => 99,
        ] + $common,
    ],
    'cards' => [],
];
