<?php

/*
 * M65.02 Cash in, cash out and recharge of an agent, and his floats on the dashboard (module key commerce.mfs_agent).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 39).
 */

return [
    'module' => 'commerce.mfs_agent',
    'reports' => [
        ['key' => 'commerce.mfs_agent.entries', 'label_bn' => 'ক্যাশ ইন, ক্যাশ আউট ও রিচার্জ', 'label_en' => 'Cash in, cash out and recharge',
            'description_bn' => 'দিন, কোম্পানি বা ধরন ধরে কতটা আর মোট কত টাকা।', 'description_en' => 'How many and how much, by day, company or kind.',
            'permission' => 'commerce.mfs_agent.float.view', 'route_web' => 'panel.mfs_entries.report', 'sort' => 68,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['commerce.mfs_agent'], 'money_permission' => 'commerce.mfs_agent.float.view', 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none'],
    ],
    'cards' => [],
];
