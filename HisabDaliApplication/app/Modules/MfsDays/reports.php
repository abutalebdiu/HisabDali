<?php

/*
 * M65.02 The matched days of an agent in the list of reports (module key commerce.mfs_agent).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 39).
 */

return [
    'module' => 'commerce.mfs_agent',
    'reports' => [
        ['key' => 'commerce.mfs_agent.days', 'label_bn' => 'দিন মিলানোর খাতা', 'label_en' => 'Matched days',
            'description_bn' => 'কোন দিন কোন ফ্লোটে বা ক্যাশে কত কম বা বেশি ছিল।', 'description_en' => 'How much was short or over, by day, float and cash.',
            'permission' => 'commerce.mfs_agent.day.close', 'route_web' => 'panel.mfs_days.report', 'sort' => 69,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['commerce.mfs_agent'], 'money_permission' => 'commerce.mfs_agent.day.close', 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none'],
    ],
    'cards' => [],
];
