<?php

/*
 * M65.04 Recharge in the list of reports (module key commerce.mfs_agent).
 * Read by App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 39).
 */

return [
    'module' => 'commerce.mfs_agent',
    'reports' => [
        [
            'key' => 'commerce.mfs_agent.recharge',
            'label_bn' => 'ফ্লেক্সিলোড ও রিচার্জ', 'label_en' => 'Flexiload and recharge',
            'description_bn' => 'কোম্পানি ও দিন ধরে কত রিচার্জ বিক্রি, কত ব্যালেন্স কেনা, আর কত আয়।',
            'description_en' => 'By company and day: recharge sold, balance bought and what was earned.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'commerce.mfs_agent.float.view', 'money_permission' => 'commerce.mfs_agent.commission.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.mfs_recharges.report', 'requires_modules' => ['commerce.mfs_agent'], 'offline' => 'none', 'sort' => 73,
        ],
    ],
    'cards' => [],
];
