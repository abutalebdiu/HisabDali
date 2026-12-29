<?php

/*
 * M48.03, M73.04, M76.03 Pay at a mosque, a school or madrasa and a doctor's
 * chamber in the list of reports. Read by App\Modules\Reports\Support\ReportRegistry with every
 * other module's reports.php. Added by hand (batch 30; the school: batch 43, the chamber: 44).
 */

$one = fn (string $area, string $route, string $bn, string $en, int $sort) => [
    'module' => $area, 'key' => $area.'.pay', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
    'label_bn' => $bn, 'label_en' => $en,
    'description_bn' => 'বছরে কার কত বেতন লেখা হয়েছে, কত দেওয়া হয়েছে আর কত বাকি; মাস ধরেও দেখা যায়।',
    'description_en' => 'What was written, given and is still owed by person or by month.',
    'permission' => $area.'.pay.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
    'requires_modules' => [$area], 'offline' => 'none', 'route_web' => $route, 'sort' => $sort,
];

return [
    'module' => 'community.mosque',
    'reports' => [
        $one('community.mosque', 'panel.mosque_pay.report', 'ইমাম, মুয়াজ্জিন ও খাদেমের বেতন', 'Pay of the imam, muazzin and khadem', 82),
        $one('education.school', 'panel.school_pay.report', 'শিক্ষক ও কর্মচারীর বেতন', 'Pay of teachers and staff', 73),
        $one('health.chamber', 'panel.chamber_pay.report', 'চেম্বারের সহকারীর বেতন', 'Pay of assistants of the chamber', 76),
    ],
];
