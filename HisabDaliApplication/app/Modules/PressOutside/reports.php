<?php

/*
 * M46.05 Work done outside in the list of reports (module key service.press). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 29).
 */

return [
    'module' => 'service.press',
    'reports' => [
        [
            'key' => 'service.press.outside',
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['service.press'],
            'permission' => 'service.press.outside.view', 'money_permission' => 'service.press.outside.bill', 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
            'label_bn' => 'বাইরে করানো ছাপার কাজ', 'label_en' => 'Printing work done outside',
            'description_bn' => 'কোন সাপ্লায়ারকে কত দেওয়া হলো, কত ভালো আর কত নষ্ট ফেরত এল, কত বিল।',
            'description_en' => 'What was given to each supplier, how many came back good and spoilt, and what was billed.',
            'route_web' => 'panel.press_outside.report', 'sort' => 123,
        ],
    ],
    'cards' => [],
];
