<?php

/*
 * M37.05 What each vehicle cost and brought in, and the parts used, in the list of reports (module key transport.vehicle).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 24).
 */

$common = [
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['transport.vehicle'],
    'permission' => 'transport.vehicle.cost.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
    'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
];

return [
    'module' => 'transport.vehicle',
    'reports' => [
        [
            'key' => 'transport.vehicle.costs',
            'label_bn' => 'গাড়ির খরচ ও আয়', 'label_en' => 'Cost and income of vehicles',
            'description_bn' => 'কোন গাড়িতে মেরামত, তেল, কাগজ আর দুর্ঘটনায় কত গেল, কত আয় হলো, কত থাকল।',
            'description_en' => 'What repairs, fuel, papers and accidents of each vehicle cost, what it brought in, and what is left.',
            'route_web' => 'panel.vehicle_costs.index', 'sort' => 70,
        ] + $common,
        [
            'key' => 'transport.vehicle.parts',
            'label_bn' => 'গাড়ির পার্টস', 'label_en' => 'Parts of vehicles',
            'description_bn' => 'কোন পার্টস কতবার, কোন কোন গাড়িতে, কত টাকার লেগেছে।',
            'description_en' => 'Which parts went into which vehicles, how often and for how much.',
            'route_web' => 'panel.vehicle_costs.parts', 'sort' => 71,
        ] + $common,
    ],
    'cards' => [],
];
