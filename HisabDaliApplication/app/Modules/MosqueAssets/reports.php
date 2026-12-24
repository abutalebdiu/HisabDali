<?php

/*
 * M48.07 Assets and waqf land of a mosque in the list of reports (module key
 * community.mosque). Read by App\Modules\Reports\Support\ReportRegistry with
 * every other module's reports.php. Added by hand (batch 30).
 */

return [
    'module' => 'community.mosque',
    'reports' => [
        [
            'key' => 'community.mosque.assets', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'label_bn' => 'মসজিদের সম্পদ ও ওয়াকফ জমির তালিকা', 'label_en' => 'Assets and waqf land of the mosque',
            'description_bn' => 'জমি, দালান ও জিনিসপত্র: কীভাবে এসেছে, মৌজা, দাগ, দলিল, কে ব্যবহার করেন, আর বছরে কত আয় এসেছে।',
            'description_en' => 'Land, buildings and things: how they came, their papers, who uses them and what they brought in.',
            'permission' => 'community.mosque.asset.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'requires_modules' => ['community.mosque'], 'offline' => 'none', 'route_web' => 'panel.mosque_assets.report', 'sort' => 83,
        ],
    ],
];
