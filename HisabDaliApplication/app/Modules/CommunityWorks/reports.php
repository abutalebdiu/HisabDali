<?php

/*
 * M51.03 Projects and events of a club in the list of reports; the big repairs
 * of a building are in FlatCosts\reports.php. Read by App\Modules\Reports\Support\ReportRegistry
 * with every other module's reports.php. Added by hand (batch 31).
 */

$report = fn (array $own) => $own + ['kind' => 'report', 'scope' => 'business', 'group' => 'money', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none'];

return [
    'module' => 'community.club',
    'reports' => [
        $report([
            'key' => 'community.club.programs', 'label_bn' => 'প্রকল্প ও অনুষ্ঠান অনুযায়ী হিসাব', 'label_en' => 'Accounts by project and event',
            'description_bn' => 'প্রতিটি প্রকল্প ও অনুষ্ঠানে কত টাকা এসেছে আর কত খরচ হয়েছে।', 'description_en' => 'What came in for and was spent on each project and event.',
            'permission' => 'community.club.program.view', 'requires_modules' => ['community.club'], 'route_web' => 'panel.club_programs.report', 'sort' => 95,
        ]),
    ],
];
