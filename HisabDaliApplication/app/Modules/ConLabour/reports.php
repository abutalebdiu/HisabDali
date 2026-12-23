<?php

/*
 * M45.03 Wages of a contractor's sites in the list of reports (module key
 * service.contractor). Read by App\Modules\Reports\Support\ReportRegistry
 * with every other module's reports.php. Added by hand (batch 28).
 */

return [
    'module' => 'service.contractor',
    'reports' => [
        [
            'key' => 'service.contractor.wages', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'label_bn' => 'সাইটের মজুরি', 'label_en' => 'Wages of sites',
            'description_bn' => 'কোন শ্রমিক, কোন সাইট বা কোন মাসে কত দিন কাজ আর কত মজুরি হলো।',
            'description_en' => 'Days worked and wages by worker, site or month.',
            'permission' => 'service.contractor.labour.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'requires_modules' => ['service.contractor'], 'offline' => 'none', 'route_web' => 'panel.con_labour.report', 'sort' => 73,
        ],
    ],
];
