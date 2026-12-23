<?php

/*
 * M42.04 Commission of a salon's staff in the list of reports (module key service.salon). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 26).
 */

$common = [
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['service.salon'],
    'permission' => 'service.salon.commission.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
    'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
];

return [
    'module' => 'service.salon',
    'reports' => [
        [
            'key' => 'service.salon.commission_month',
            'label_bn' => 'কর্মীদের কমিশন, মাস ধরে', 'label_en' => 'Staff commission of a month',
            'description_bn' => 'মাসে কে কত সেবা দিলেন, কত কমিশন হলো, কত যোগ বা বাদ।',
            'description_en' => 'What each person did in a month, their commission, and what was added or taken off.',
            'route_web' => 'panel.salon_commission.index', 'sort' => 92,
        ] + $common,
        [
            'key' => 'service.salon.commission_staff',
            'label_bn' => 'এক কর্মীর কমিশন, বিল ধরে', 'label_en' => 'Commission of one person, bill by bill',
            'description_bn' => 'কোন বিলের কোন সেবায় কোন নিয়মে কত কমিশন।',
            'description_en' => 'Which service on which bill gave how much, and by which rule.',
            'route_web' => 'panel.salon_commission.person', 'sort' => 93,
        ] + $common,
    ],
    'cards' => [],
];
