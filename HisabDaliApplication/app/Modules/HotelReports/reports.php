<?php

/*
 * M69.06 Occupancy and income of rooms in the list of reports (module key service.hotel). Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 41).
 */

return [
    'module' => 'service.hotel',
    'reports' => [
        [
            'key' => 'service.hotel.occupancy',
            'label_bn' => 'রুম ভরা ও আয়', 'label_en' => 'Occupancy and income of rooms',
            'description_bn' => 'কত রাত রুম ভরা ছিল, এক রাতের গড় দাম আর রুমের আয়; দিন, মাস, রুমের ধরন, রুম আর কে অতিথি পাঠাল ধরে।',
            'description_en' => 'Nights the rooms were taken, average price of a night and income; by day, month, kind, room and who sent the guest.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade',
            'permission' => 'service.hotel.report.view', 'money_permission' => 'service.hotel.bill.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.hotel_reports.index', 'requires_modules' => ['service.hotel'], 'offline' => 'none', 'sort' => 131,
        ],
    ],
    'cards' => [],
];
