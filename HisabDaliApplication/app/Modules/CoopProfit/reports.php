<?php

/*
 * M49.05 Shared profit of an association in the list of reports. Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's
 * reports.php. Added by hand (batch 31).
 */

return [
    'module' => 'community.association',
    'reports' => [
        [
            'key' => 'community.association.profit', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'label_bn' => 'মুনাফা বণ্টন', 'label_en' => 'Shared profit',
            'description_bn' => 'কোন বছরের মুনাফা কীভাবে ভাগ হয়েছে, আর কোন সদস্য কত পেয়েছেন, কত এখনো পাবেন।',
            'description_en' => 'How the profit of each year was shared, and what each member got and has still to get.',
            'permission' => 'community.association.profit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'requires_modules' => ['community.association'], 'offline' => 'none', 'route_web' => 'panel.coop_profit.report', 'sort' => 83,
        ],
    ],
];
