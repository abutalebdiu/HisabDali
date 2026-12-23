<?php

/*
 * M40.02 Fuel and mileage of vehicles in the list of reports (module key transport.fleet). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 25).
 */

$common = [
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['transport.fleet'],
    'permission' => 'transport.fleet.fuel.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
    'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
];

return [
    'module' => 'transport.fleet',
    'reports' => [
        [
            'key' => 'transport.fleet.fills',
            'label_bn' => 'তেল ভরার তালিকা', 'label_en' => 'Fuel, fill by fill',
            'description_bn' => 'কোন গাড়িতে কবে কত তেল বা গ্যাস, কত টাকায়, কে চালাচ্ছিলেন।',
            'description_en' => 'Which vehicle was filled when, how much, for how much and who drove.',
            'route_web' => 'panel.fuel_logs.index', 'sort' => 80,
        ] + $common,
        [
            'key' => 'transport.fleet.month',
            'label_bn' => 'মাসের তেল, গাড়ি ধরে', 'label_en' => 'Fuel of a month by vehicle',
            'description_bn' => 'মাসে কোন গাড়িতে কত তেল, কত টাকা, লিটারে কত কিলোমিটার।',
            'description_en' => 'How much fuel each vehicle took in a month, for how much, and how far it went on a litre.',
            'route_web' => 'panel.fuel_logs.month', 'sort' => 81,
        ] + $common,
        [
            'key' => 'transport.fleet.rounds',
            'label_bn' => 'গাড়ির মাইলেজ', 'label_en' => 'Mileage of a vehicle',
            'description_bn' => 'একবার পুরো ট্যাংক থেকে আরেকবার পুরো ট্যাংক পর্যন্ত কত কিলোমিটার, কত তেল।',
            'description_en' => 'How far it went, and on how much, from one full tank to the next.',
            'route_web' => 'panel.fuel_logs.rounds', 'sort' => 82,
        ] + $common,
        [
            'key' => 'transport.fleet.drivers',
            'label_bn' => 'তেল ও মাইলেজ, চালক ধরে', 'label_en' => 'Fuel and mileage by driver',
            'description_bn' => 'কোন চালকের হাতে কত তেল আর লিটারে কত কিলোমিটার।',
            'description_en' => 'How much fuel each driver took and how far each went on a litre.',
            'route_web' => 'panel.fuel_logs.drivers', 'sort' => 83,
        ] + $common,
        [
            'key' => 'transport.fleet.pumps',
            'label_bn' => 'তেল, পাম্প ধরে', 'label_en' => 'Fuel by pump',
            'description_bn' => 'কোন পাম্প থেকে কত তেল, আর পাম্পে কত বাকি।',
            'description_en' => 'How much came from each pump, and what is owed to it.',
            'route_web' => 'panel.fuel_logs.pumps', 'sort' => 84,
        ] + $common,
    ],
    'cards' => [],
];
