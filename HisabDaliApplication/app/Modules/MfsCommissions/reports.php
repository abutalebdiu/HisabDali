<?php

/*
 * M65.03 The commission of an agent in the list of reports (module key
 * commerce.mfs_agent). Read by App\Modules\Reports\Support\ReportRegistry.
 * Added by hand (batch 39).
 */

return [
    'module' => 'commerce.mfs_agent',
    'reports' => [
        [
            'key' => 'commerce.mfs_agent.commissions',
            'label_bn' => 'এজেন্টের কমিশন', 'label_en' => 'Commission of an agent',
            'description_bn' => 'কোন কোম্পানির কত কাজ, আপনার হারে কত কমিশন আসার কথা, কত এসেছে, কত আসেনি।',
            'description_en' => 'By company: what was done, the commission that should have come by your rates, what came and what has not come yet.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'commerce.mfs_agent.commission.view', 'money_permission' => 'commerce.mfs_agent.commission.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.mfs_commissions.index', 'requires_modules' => ['commerce.mfs_agent'], 'offline' => 'none', 'sort' => 72,
        ],
    ],
    'cards' => [],
];
