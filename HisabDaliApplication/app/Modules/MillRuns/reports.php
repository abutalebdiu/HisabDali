<?php

/*
 * M61.01 Paddy bought, dried and milled in the list of reports (module key agri.rice_mill). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 37).
 */

$more = ['kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['agri.rice_mill'], 'business_types' => ['ricemill'], 'permission' => 'agri.rice_mill.mill.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx'], 'offline' => 'none'];

return [
    'module' => 'agri.rice_mill',
    'reports' => [
        ['key' => 'agri.rice_mill.paddy_buys', 'label_bn' => 'ধান কেনার তালিকা', 'label_en' => 'Paddy bought',
            'description_bn' => 'কোন দিন কার কাছ থেকে কত ধান, ধলতা, দাম আর গড়ে এক মণের দাম।', 'description_en' => 'Paddy by day and seller, with what was taken off, the price and the average of a maund.',
            'route_web' => 'panel.paddy_buys.index', 'sort' => 83] + $more,
        ['key' => 'agri.rice_mill.runs', 'label_bn' => 'শুকানো ও ভাঙানোর তালিকা', 'label_en' => 'Drying and milling',
            'description_bn' => 'কোন দিন কত ধান শুকানো বা ভাঙানো, কী কী পাওয়া গেল।', 'description_en' => 'What was dried or milled each day and what came out.',
            'route_web' => 'panel.mill_runs.index', 'sort' => 84] + $more,
        ['key' => 'agri.rice_mill.paddy_to_rice', 'label_bn' => 'ধান থেকে চাল', 'label_en' => 'Paddy to rice',
            'description_bn' => 'কেনা, শুকানো ও ভাঙানো ধান, চাল, কুঁড়া, খুদ ও তুষ শতকরা হিসাবে, আর গুদামে কত আছে।', 'description_en' => 'Paddy bought, dried and milled; rice, bran, broken rice and husk in percent; what is in the store.',
            'route_web' => 'panel.mill_runs.report', 'sort' => 85] + $more,
    ],
    'cards' => [],
];
