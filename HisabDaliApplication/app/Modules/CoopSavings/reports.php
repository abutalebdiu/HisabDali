<?php

/*
 * M49.02 Savings of the members of an association in the list of reports.
 * Read by App\Modules\Reports\Support\ReportRegistry with every other
 * module's reports.php. Added by hand (batch 30).
 */

return [
    'module' => 'community.association',
    'reports' => [
        [
            'key' => 'community.association.savings', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'label_bn' => 'সদস্যদের সঞ্চয়', 'label_en' => 'Savings of members',
            'description_bn' => 'কোন মাসে, কোন দলে বা কোন সদস্যের কত সঞ্চয় জমা, কত ফেরত আর কত জরিমানা।',
            'description_en' => 'Savings taken, paid back and fines by month, group or member.',
            'permission' => 'community.association.saving.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'requires_modules' => ['community.association'], 'offline' => 'none', 'route_web' => 'panel.coop_savings.report', 'sort' => 82,
        ],
    ],
];
