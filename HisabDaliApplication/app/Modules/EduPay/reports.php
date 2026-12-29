<?php

/*
 * M74.04 Pay of the teachers of a coaching centre in the list of reports.
 * Read by App\Modules\Reports\Support\ReportRegistry with every other
 * module's reports.php. Added by hand (batch 44).
 */
return [
    'module' => 'education.coaching',
    'reports' => [[
        'module' => 'education.coaching', 'key' => 'education.coaching.pay', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
        'label_bn' => 'শিক্ষকের সম্মানী', 'label_en' => 'Pay of teachers',
        'description_bn' => 'কোন শিক্ষকের আর কোন ব্যাচের জন্য কত সম্মানী লেখা হয়েছে, কত দেওয়া হয়েছে আর কত বাকি।',
        'description_en' => 'Pay written, given and still owed, by teacher, by batch or by month.',
        'permission' => 'education.coaching.pay.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
        'requires_modules' => ['education.coaching'], 'offline' => 'none', 'route_web' => 'panel.coaching_pay.report', 'sort' => 74,
    ]],
];
