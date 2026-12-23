<?php

/*
 * M47.06 Profit of the projects of a freelancer, and money from abroad, in the list of reports (module key service.freelance). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 29).
 */

$same = [
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['service.freelance'],
    'permission' => 'service.freelance.profit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
    'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
];

return [
    'module' => 'service.freelance',
    'reports' => [
        [
            'key' => 'service.freelance.project_profit',
            'label_bn' => 'প্রকল্পের লাভ', 'label_en' => 'Profit of projects',
            'description_bn' => 'কোন প্রকল্পে কত এসেছে, ফি ও টিমে কত গেছে, কত থাকছে আর ঘণ্টায় কত পড়ছে।',
            'description_en' => 'What each project brought in, what fees and the team took, what is left, and what an hour came to.',
            'route_web' => 'panel.free_profit.index', 'sort' => 98,
        ] + $same,
        [
            'key' => 'service.freelance.foreign_earnings',
            'label_bn' => 'বিদেশি আয়ের তালিকা', 'label_en' => 'List of foreign earnings',
            'description_bn' => 'বিদেশ থেকে আসা টাকা, ব্যাংক কত কর কেটেছে আর কোন সনদ এখনো আসেনি। কর উপদেষ্টাকে দেওয়ার জন্য।',
            'description_en' => 'Money that came from abroad, the tax the bank took, and which certificates are still missing. For the tax adviser.',
            'route_web' => 'panel.free_profit.foreign', 'sort' => 99,
        ] + $same,
    ],
    'cards' => [],
];
