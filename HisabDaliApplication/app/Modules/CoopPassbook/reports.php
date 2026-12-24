<?php

/*
 * M49.04 The society by month in the list of reports (module key
 * community.association). Read by App\Modules\Reports\Support\ReportRegistry
 * with every other module's reports.php. Added by hand (batch 30).
 */

return [
    'module' => 'community.association',
    'reports' => [
        [
            'key' => 'community.association.society', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'label_bn' => 'সমিতির মাসের হিসাব', 'label_en' => 'The association by month',
            'description_bn' => 'মাসে মাসে সদস্য, সঞ্চয়, শেয়ার, ঋণ, ফি, জরিমানা, খরচ আর হাতে থাকা টাকা।',
            'description_en' => 'Members, savings, shares, loans, fees, fines, costs and money in hand month by month.',
            'permission' => 'community.association.passbook.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'requires_modules' => ['community.association'], 'offline' => 'none', 'route_web' => 'panel.coop_report.index', 'sort' => 81,
        ],
    ],
];
