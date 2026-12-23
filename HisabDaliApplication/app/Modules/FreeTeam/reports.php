<?php

/*
 * M47.04 The team of a freelancer or an IT agency in the list of reports
 * (module key service.freelance). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's
 * reports.php. Added by hand (batch 29).
 */

return [
    'module' => 'service.freelance',
    'reports' => [
        [
            'key' => 'service.freelance.team', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'label_bn' => 'টিমের পারিশ্রমিক', 'label_en' => 'Pay of the team',
            'description_bn' => 'কোন মানুষ, কোন প্রকল্প বা কোন মাসে কত ঘণ্টা কাজ, কত পারিশ্রমিক আর কত দেওয়া হলো।',
            'description_en' => 'Hours, what was earned and what was paid by person, project or month.',
            'permission' => 'service.freelance.team.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'requires_modules' => ['service.freelance'], 'offline' => 'none', 'route_web' => 'panel.free_team.report', 'sort' => 78,
        ],
    ],
];
