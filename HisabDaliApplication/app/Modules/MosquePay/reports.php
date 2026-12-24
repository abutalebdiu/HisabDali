<?php

/*
 * M48.03 Pay at a mosque in the list of reports (module key
 * community.mosque). Read by App\Modules\Reports\Support\ReportRegistry with
 * every other module's reports.php. Added by hand (batch 30).
 */

return [
    'module' => 'community.mosque',
    'reports' => [
        [
            'key' => 'community.mosque.pay', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'label_bn' => 'ইমাম, মুয়াজ্জিন ও খাদেমের বেতন', 'label_en' => 'Pay of the imam, muazzin and khadem',
            'description_bn' => 'বছরে কার কত বেতন লেখা হয়েছে, কত দেওয়া হয়েছে আর কত বাকি; মাস ধরেও দেখা যায়।',
            'description_en' => 'What was written, given and is still owed by person or by month.',
            'permission' => 'community.mosque.pay.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'requires_modules' => ['community.mosque'], 'offline' => 'none', 'route_web' => 'panel.mosque_pay.report', 'sort' => 82,
        ],
    ],
];
