<?php

/*
 * M46.04 Paper and ink, and what jobs cost, in the list of reports (module key service.press). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 29).
 */

$common = ['kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['service.press'], 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none'];

return [
    'module' => 'service.press',
    'reports' => [
        ['key' => 'service.press.paper', 'permission' => 'service.press.stock.view', 'label_bn' => 'ছাপায় লাগা কাগজ ও কালি', 'label_en' => 'Paper and ink used in printing',
            'description_bn' => 'কোন কাজে হিসাবে কত শিট ছিল, কত লাগল, কত নষ্ট হলো; মাস ধরে কোন জিনিস কত লাগল।', 'description_en' => 'Sheets reckoned, used and spoilt for each job; what was used of each item in each month.',
            'route_web' => 'panel.press_stock.report', 'sort' => 121] + $common,
        ['key' => 'service.press.job_costs', 'permission' => 'service.press.estimate.cost', 'label_bn' => 'ছাপার কাজের খরচ', 'label_en' => 'What printing jobs cost',
            'description_bn' => 'কাজের দাম, কাগজ-কালি, বাইরের কাজ আর অন্য খরচ, শেষে কত থাকল।', 'description_en' => 'The price of each job, paper and ink, work done outside, other expenses, and what is left.',
            'route_web' => 'panel.press_costs.index', 'group' => 'money', 'sort' => 122] + $common,
    ],
    'cards' => [],
];
