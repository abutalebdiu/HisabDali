<?php

/*
 * M59.01 Animals bought for fattening in the list of reports. Read by App\Modules\Reports\Support\ReportRegistry with every
 * other module's reports.php. Added by hand (batch 36).
 */

return [
    'module' => 'agri.livestock',
    'reports' => [
        [
            'key' => 'agri.livestock.fat_buys',
            'label_bn' => 'পশু কেনার তালিকা', 'label_en' => 'Animals bought',
            'description_bn' => 'কোন দিন কোন হাট থেকে কয়টি পশু কেনা, দাম, হাসিল, দালাল ও গাড়িভাড়া।',
            'description_en' => 'Animals bought by day and haat, with the price, toll, broker and carriage.',
            'route_web' => 'panel.fat_buys.index', 'sort' => 79,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['agri.livestock'], 'business_types' => ['cattle'],
            'permission' => 'agri.livestock.profit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx'], 'offline' => 'none',
        ],
    ],
    'cards' => [],
];
