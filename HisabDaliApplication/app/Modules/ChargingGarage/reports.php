<?php

/*
 * M40.04 The charging garage in the list of reports (module key transport.charging). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 26).
 */

$common = [
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['transport.charging'],
    'permission' => 'transport.charging.log.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
    'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
];

return [
    'module' => 'transport.charging',
    'reports' => [
        [
            'key' => 'transport.charging.logs',
            'label_bn' => 'চার্জের খাতা', 'label_en' => 'Charge book',
            'description_bn' => 'কোন রাতে কোন গাড়ি চার্জ হলো, কত ইউনিট, কত টাকা, কত বাকি।',
            'description_en' => 'Which vehicle was charged on which night, the units, the sum and what went on account.',
            'route_web' => 'panel.charging.logs', 'sort' => 90,
        ] + $common,
        [
            'key' => 'transport.charging.month',
            'label_bn' => 'চার্জিং গ্যারেজ, মাসে গ্রাহক ধরে', 'label_en' => 'Charging garage, a month by customer',
            'description_bn' => 'মাসে কোন গ্রাহকের কয়টি চার্জ, কত বিল, কত পাওয়া গেছে।',
            'description_en' => 'Charges, bills and money received of each customer in a month.',
            'route_web' => 'panel.charging.month', 'sort' => 91,
        ] + $common,
        [
            'key' => 'transport.charging.dues',
            'label_bn' => 'চার্জিং গ্যারেজের বাকি', 'label_en' => 'Dues of the charging garage',
            'description_bn' => 'গ্যারেজের কোন গ্রাহকের কাছে কত বাকি, কত পুরনো।',
            'description_en' => 'What each customer of the garage owes and how old it is.',
            'route_web' => 'panel.charging.dues', 'sort' => 92,
        ] + $common,
        ['permission' => 'transport.charging.setup.manage',
            'key' => 'transport.charging.power',
            'label_bn' => 'চার্জিং গ্যারেজের বিদ্যুৎ ও আয়', 'label_en' => 'Electricity and income of the charging garage',
            'description_bn' => 'মাসে মাসে মিটারের ইউনিট, বিদ্যুতের বিল আর চার্জের আয়।',
            'description_en' => 'Units of the meter, the electricity bill and the income of charging, month by month.',
            'route_web' => 'panel.charging.power', 'sort' => 93,
        ] + $common,
    ],
    'cards' => [],
];
